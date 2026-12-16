<?php

declare(strict_types=1);

namespace UniversalMime\Wire\Header;

use UniversalMime\Attributes\RFC;
use UniversalMime\Wire\Line;

/**
 * A complete block of RAW headers according to RFC 5322.
 * Not yet decoded into Header objects, only grouped and unfolded.
 */
#[RFC([
    ['5322', 'Header Section Structure and Unfolding Rules'],
])]
final class RawHeaderBlock
{
    /** @var list<string> */
    private array $rawLines = [];

    /** @var list<string> fields unfolded as their lines arrive */
    private array $fields = [];

    private bool $complete = false;

    public function __construct(
        private readonly HeaderCodec $codec = new HeaderCodec(),
    ) {
    }

    /**
     * Adds a raw line. Detects the end of the headers (empty line).
     */
    public function addLine(RawHeaderLine $line): void
    {
        $this->addRawLine($line->raw);
    }

    /**
     * Same as addLine(), straight from the line read: the parsers call it once per header line.
     */
    public function addRawLine(string $line): void
    {
        if ($this->complete) {
            return; // headers already complete, ignored
        }

        $this->rawLines[] = $line;

        // End of headers: empty line
        if ($line === Line::CRLF || $line === Line::LF || $line === '') {
            $this->complete = true;
            return;
        }

        // Fields are unfolded as lines arrive, without an object per line. A continuation with
        // no field before it starts a field of its own.
        $last = array_key_last($this->fields);
        if (($line[0] === ' ' || $line[0] === "\t") && $last !== null) {
            $this->fields[$last] .= $this->codec->unfoldedContinuation($line);
        } else {
            $this->fields[] = rtrim($line, Line::CRLF);
        }
    }

    public function isComplete(): bool
    {
        return $this->complete;
    }

    /**
     * Returns all the RAW lines.
     * @return RawHeaderLine[]
     */
    public function rawLines(): array
    {
        return array_map(static fn (string $line): RawHeaderLine => new RawHeaderLine($line), $this->rawLines);
    }

    /**
     * The lines as read, line endings included.
     */
    public function text(): string
    {
        return implode('', $this->rawLines);
    }

    /**
     * Returns the unfolded fields, ready for splitField().
     *
     * @return string[] list of unfolded fields ("Subject: hello world")
     */
    public function unfoldedFields(): array
    {
        return $this->fields;
    }
}
