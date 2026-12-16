<?php

declare(strict_types=1);

namespace UniversalMime\Wire\Header;

use UniversalMime\Attributes\RFC;

/**
 * A complete block of RAW headers according to RFC 5322.
 * Not yet decoded into Header objects, only grouped and unfolded.
 */
#[RFC([
    ['5322', 'Header Section Structure and Unfolding Rules'],
])]
final class RawHeaderBlock
{
    /** @var RawHeaderLine[] */
    private array $lines = [];

    /** @var array<int, RawHeaderLine[]> lines grouped by header field */
    private array $groups = [];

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
        if ($this->complete) {
            return; // headers already complete, ignored
        }

        $this->lines[] = $line;

        // End of headers: empty line
        if ($line->isBlank()) {
            $this->complete = true;
            return;
        }

        // New group or continuation
        $isContinuation = $line->isContinuation();

        if ($isContinuation && !empty($this->groups)) {
            $index = array_key_last($this->groups);
            $this->groups[$index][] = $line;
        } else {
            // New entry
            $this->groups[] = [$line];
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
        return $this->lines;
    }

    /**
     * Returns the unfolded fields, ready for splitField().
     *
     * @return string[] list of unfolded fields ("Subject: hello world")
     */
    public function unfoldedFields(): array
    {
        $out = [];

        foreach ($this->groups as $group) {
            $out[] = $this->codec->unfold($group);
        }

        return $out;
    }
}
