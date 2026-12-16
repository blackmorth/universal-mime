<?php

declare(strict_types=1);

namespace UniversalMime\Wire\Header;

use UniversalMime\Attributes\RFC;
use UniversalMime\Wire\Line;

/**
 * A raw line of a MIME/Message header according to RFC 5322.
 * No parsing, no unfolding, no trimming. Holds the CRLF if present.
 */
#[RFC([
    ['5322', 'Internet Message Format (Header Fields and Line Folding)'],
])]
final class RawHeaderLine
{
    public function __construct(
        public readonly string $raw,
    ) {
    }

    /**
     * Tells whether the current line is a continuation (folded line).
     * RFC 5322 section 2.2.3: lines beginning with WSP = continuation.
     */
    public function isContinuation(): bool
    {
        if ($this->isBlank()) {
            return false;
        }

        $first = $this->raw[0] ?? '';
        return $first === ' ' || $first === "\t";
    }

    /**
     * Returns the line without CRLF. Handy for some fast codecs.
     */
    public function withoutCrlf(): string
    {
        return rtrim($this->raw, Line::CRLF);
    }

    /**
     * The empty line ending the headers. A lone LF is accepted: it is the form
     * of messages saved to a file on Unix.
     */
    public function isBlank(): bool
    {
        return \in_array($this->raw, ['', Line::CRLF, Line::LF], true);
    }
}
