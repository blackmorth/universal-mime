<?php

declare(strict_types=1);

namespace UniversalMime\Parser\Stream;

use UniversalMime\Attributes\RFC;
use UniversalMime\Wire\Header\RawHeaderBlock;
use UniversalMime\Wire\Header\RawHeaderLine;
use UniversalMime\Wire\Message\RawMessage;

/**
 * Splits a multipart body into parts, read one by one on demand.
 * Preamble and epilogue are ignored. A missing final delimiter is tolerated.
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
                yield new RawMessage($this->readHeaders(), DelimitedBody::read($this->stream, $this->isAnyDelimiter(...)));
            }
        }
    }

    private function readHeaders(): RawHeaderBlock
    {
        $headers = new RawHeaderBlock();

        while (!$headers->isComplete() && ($line = $this->stream->readLine()) !== null) {
            if ($this->isAnyDelimiter($line)) {
                $this->stream->unshift($line);
                break;
            }
            $headers->addLine(new RawHeaderLine($line));
        }

        return $headers;
    }

    private function isAnyDelimiter(string $line): bool
    {
        // Almost every line is content: rule them out before copying them.
        if (!str_starts_with($line, $this->delimiter)) {
            return false;
        }

        $line = $this->withoutPadding($line);

        return $line === $this->delimiter || $line === $this->closeDelimiter;
    }

    private function withoutPadding(string $line): string
    {
        return rtrim($line, " \t\r\n");
    }
}
