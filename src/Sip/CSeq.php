<?php

declare(strict_types=1);

namespace UniversalMime\Sip;

use UniversalMime\Attributes\RFC;
use UniversalMime\Exception\ParseException;

/**
 * `CSeq: 314159 INVITE`: orders the requests of a dialog, and ties a response to its request.
 */
#[RFC([
    ['3261', '§20.16 CSeq'],
])]
final class CSeq
{
    public function __construct(
        public readonly int $sequence,
        public readonly string $method,
    ) {}

    /**
     * @throws ParseException
     */
    public static function fromValue(string $value): self
    {
        // §8.1.1.5: the number is an unsigned 32-bit integer.
        if (preg_match('/^\s*(\d{1,10})\s+([A-Za-z0-9.!%*_+`\'~-]+)\s*$/D', $value, $match) !== 1 || (int) $match[1] > 0xFFFFFFFF) {
            throw new ParseException("Invalid CSeq: {$value}");
        }

        return new self((int) $match[1], $match[2]);
    }

    public function toHeaderValue(): string
    {
        return $this->sequence . ' ' . $this->method;
    }
}
