<?php

declare(strict_types=1);

namespace UniversalMime\Reassembly;

use UniversalMime\Attributes\RFC;
use UniversalMime\Exception\ParseException;
use UniversalMime\Model\HeaderBag;

/**
 * Position of an MSRP chunk in its message. Only the start is reliable: a send may
 * be interrupted before the announced end, so the received length is authoritative.
 */
#[RFC([
    ['4975', 'Message Session Relay Protocol: Chunking (section 5.1)'],
])]
final class MsrpByteRange
{
    private function __construct(public readonly int $start)
    {
    }

    public static function of(HeaderBag $headers): self
    {
        $value = $headers->get('Byte-Range')?->value;
        if ($value === null) {
            return new self(1);
        }

        if (!preg_match('/^(\d{1,15})-(?:\d{1,15}|\*)\/(?:\d{1,15}|\*)$/D', $value, $match) || (int) $match[1] < 1) {
            throw new ParseException('Byte-Range invalide.');
        }

        return new self((int) $match[1]);
    }

    /**
     * True if the message is only a piece: its body can be neither decoded nor split
     * into parts before reassembly.
     */
    public static function isFragment(HeaderBag $headers, string $flag): bool
    {
        return $flag !== '$' || self::of($headers)->start > 1;
    }
}
