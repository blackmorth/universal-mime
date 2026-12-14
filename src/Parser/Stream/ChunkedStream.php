<?php

declare(strict_types=1);

namespace UniversalMime\Parser\Stream;

use UniversalMime\Attributes\RFC;
use UniversalMime\Exception\ParseException;

/**
 * Décode un corps "Transfer-Encoding: chunked" au fil de la lecture.
 * Les extensions de chunk et les trailers sont lus puis ignorés ; le flux
 * sous-jacent est laissé juste après le message.
 */
#[RFC([
    ['9112', 'HTTP/1.1: Chunked Transfer Coding (section 7.1)'],
])]
final class ChunkedStream implements StreamInterface
{
    use ReadsLinesFromBlocks;

    /** Au-delà, hexdec() rendrait un float et la taille serait fausse. */
    private const MAX_SIZE_DIGITS = 15;

    private string $pushback = '';
    private int $remainingInChunk = 0;
    private bool $finished = false;

    public function __construct(private readonly StreamInterface $stream)
    {
    }

    public function read(int $length): ?string
    {
        if ($this->pushback !== '') {
            $data = substr($this->pushback, 0, $length);
            $this->pushback = substr($this->pushback, strlen($data));

            return $data;
        }

        if ($this->remainingInChunk === 0 && !$this->finished) {
            $this->openNextChunk();
        }

        if ($this->finished) {
            return null;
        }

        $data = $this->stream->read(min($length, $this->remainingInChunk));
        if ($data === null || ($data === '' && $this->stream->eof())) {
            throw new ParseException('Corps chunked tronqué.');
        }

        $this->remainingInChunk -= strlen($data);
        if ($this->remainingInChunk === 0 && $data !== '') {
            $this->expectEndOfChunk();
        }

        return $data;
    }

    public function eof(): bool
    {
        return $this->pushback === '' && $this->finished;
    }

    public function close(): void
    {
        $this->stream->close();
    }

    public function rewind(): void
    {
        throw new \LogicException('Un flux chunked ne peut pas être relu ; utiliser Body::contents().');
    }

    public function write(string $data): void
    {
        throw new \LogicException('Un flux chunked est en lecture seule.');
    }

    public function unshift(string $data): void
    {
        $this->pushback = $data . $this->pushback;
    }

    private function openNextChunk(): void
    {
        $line = $this->stream->readLine();
        if ($line === null) {
            throw new ParseException('Corps chunked tronqué : dernier chunk absent.');
        }

        $size = trim(explode(';', $line, 2)[0]);
        if (!ctype_xdigit($size) || strlen($size) > self::MAX_SIZE_DIGITS) {
            throw new ParseException('Taille de chunk invalide.');
        }

        $this->remainingInChunk = (int) hexdec($size);
        if ($this->remainingInChunk === 0) {
            $this->skipTrailers();
            $this->finished = true;
        }
    }

    private function expectEndOfChunk(): void
    {
        $line = $this->stream->readLine();
        if ($line !== "\r\n" && $line !== "\n") {
            throw new ParseException('Chunk plus long que la taille annoncée, ou tronqué.');
        }
    }

    private function skipTrailers(): void
    {
        do {
            $line = $this->stream->readLine();
        } while ($line !== null && $line !== "\r\n" && $line !== "\n");
    }
}
