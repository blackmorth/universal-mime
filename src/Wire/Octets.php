<?php

declare(strict_types=1);

namespace UniversalMime\Wire;

/**
 * Questions about the octets of a string, asked wherever the choice of an encoding depends on them.
 */
final class Octets
{
    /** An octet ≥ 0x80: UTF-8 or another charset, to encode for 7-bit transport. */
    public static function hasEightBit(string $value): bool
    {
        return (bool) preg_match('/[\x80-\xFF]/', $value);
    }

    /** RFC 2045 §2.7: no NUL octet and no octet ≥ 0x80 (line length is not checked). */
    public static function isSevenBit(string $value): bool
    {
        return !preg_match('/[^\x01-\x7F]/', $value);
    }
}
