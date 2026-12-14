<?php

declare(strict_types=1);

namespace UniversalMime\Parser\Stream;

use UniversalMime\Attributes\RFC;
use UniversalMime\Wire\Header\RawHeaderBlock;
use UniversalMime\Wire\Header\RawHeaderLine;
use UniversalMime\Wire\Message\RawMessage;

/**
 * Découpe un corps multipart en parties, lues une par une à la demande.
 * Préambule et épilogue sont ignorés. Un délimiteur final absent est toléré.
 *
 * @implements \IteratorAggregate<int, RawMessage>
 */
#[RFC([
    ['2046', 'Multipart Media Type: Common Syntax (section 5.1.1)'],
])]
final class MultipartStream implements \IteratorAggregate
{
    private readonly string $delimiter;
    private readonly string $closeDelimiter;

    public function __construct(
        private readonly StreamInterface $stream,
        string $boundary,
    ) {
        $this->delimiter = '--' . $boundary;
        $this->closeDelimiter = '--' . $boundary . '--';
    }

    /**
     * @return \Generator<int, RawMessage>
     */
    public function getIterator(): \Generator
    {
        while (($line = $this->stream->readLine()) !== null) {
            $line = $this->withoutPadding($line);

            if ($line === $this->closeDelimiter) {
                return;
            }

            if ($line === $this->delimiter) {
                yield new RawMessage($this->readHeaders(), $this->readBody());
            }
        }
    }

    private function readHeaders(): RawHeaderBlock
    {
        $headers = new RawHeaderBlock();

        while (!$headers->isComplete() && ($line = $this->readLineBeforeDelimiter()) !== null) {
            $headers->addLine(new RawHeaderLine($line));
        }

        return $headers;
    }

    private function readBody(): MemoryStream
    {
        $body = new MemoryStream();
        $pendingLineBreak = '';

        while (($line = $this->readLineBeforeDelimiter()) !== null) {
            $content = preg_replace('/\r?\n\z/', '', $line) ?? $line;
            $body->write($pendingLineBreak . $content);
            $pendingLineBreak = substr($line, strlen($content));
        }

        // RFC 2046 §5.1.1 : le saut de ligne qui précède un délimiteur lui appartient.
        // Sans délimiteur (message tronqué), il fait partie du corps.
        if ($this->stream->eof()) {
            $body->write($pendingLineBreak);
        }

        return $body;
    }

    /**
     * Rend null sur un délimiteur, qui reste à lire dans le flux, ou en fin de flux.
     */
    private function readLineBeforeDelimiter(): ?string
    {
        $line = $this->stream->readLine();
        if ($line === null) {
            return null;
        }

        $candidate = $this->withoutPadding($line);
        if ($candidate === $this->delimiter || $candidate === $this->closeDelimiter) {
            $this->stream->unshift($line);

            return null;
        }

        return $line;
    }

    private function withoutPadding(string $line): string
    {
        return rtrim($line, " \t\r\n");
    }
}
