<?php

declare(strict_types=1);

namespace UniversalMime\Parser\Stream;

use UniversalMime\Attributes\RFC;
use UniversalMime\Exception\ParseException;

/**
 * Decodes a "Transfer-Encoding: chunked" body as it is read.
 * Chunk extensions and trailers are read then ignored; the underlying
 * stream is left right after the message.
 */
#[RFC([
    ['9112', 'HTTP/1.1: Chunked Transfer Coding (section 7.1)'],
])]
final class ChunkedStream implements StreamInterface
{
    use BuffersReads;

    /** Beyond this, hexdec() would return a float and the size would be wrong. */
    private const MAX_SIZE_DIGITS = 15;

    private int $remainingInChunk = 0;
    private bool $finished = false;

    public function __construct(private readonly StreamInterface $stream)
    {
    }

    private function readSource(int $length): ?string
    {
        if ($this->remainingInChunk === 0 && !$this->finished) {
            $this->openNextChunk();
        }

        if ($this->finished) {
            return null;
        }

        $data = $this->stream->read(min($length, $this->remainingInChunk));
        if ($data === null || ($data === '' && $this->stream->eof())) {
            throw new ParseException('Truncated chunked body.');
        }

        $this->remainingInChunk -= \strlen($data);
        if ($this->remainingInChunk === 0 && $data !== '') {
            $this->expectEndOfChunk();
        }

        return $data;
    }

    private function isSourceExhausted(): bool
    {
        return $this->finished;
    }

    public function close(): void
    {
        $this->stream->close();
    }

    public function rewind(): void
    {
        throw new \LogicException('A chunked stream cannot be reread; use Body::contents().');
    }

    public function write(string $data): void
    {
        throw new \LogicException('A chunked stream is read-only.');
    }

    private function openNextChunk(): void
    {
        $line = $this->stream->readLine();
        if ($line === null) {
            throw new ParseException('Truncated chunked body: last chunk missing.');
        }

        $size = trim(explode(';', $line, 2)[0]);
        if (!ctype_xdigit($size) || \strlen($size) > self::MAX_SIZE_DIGITS) {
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
            throw new ParseException('Chunk longer than its announced size, or truncated.');
        }
    }

    private function skipTrailers(): void
    {
        do {
            $line = $this->stream->readLine();
        } while ($line !== null && $line !== "\r\n" && $line !== "\n");
    }
}
