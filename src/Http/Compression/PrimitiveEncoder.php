<?php

declare(strict_types=1);

namespace UniversalMime\Http\Compression;

use UniversalMime\Attributes\RFC;

/**
 * Inverse de ByteCursor.
 *
 * @internal
 */
#[RFC([
    ['7541', 'HPACK: Primitive Type Representations (section 5)'],
])]
final class PrimitiveEncoder
{
    /**
     * @param int $firstBits bits to place before the integer in the first octet
     */
    public static function integer(int $value, int $prefixBits, int $firstBits = 0): string
    {
        $mask = (1 << $prefixBits) - 1;
        if ($value < $mask) {
            return \chr(($firstBits | $value) & 0xFF);
        }

        $encoded = \chr(($firstBits | $mask) & 0xFF);
        for ($value -= $mask; $value >= 0x80; $value >>= 7) {
            $encoded .= \chr(($value & 0x7F) | 0x80);
        }

        return $encoded . \chr($value & 0x7F);
    }

    public static function string(string $text, int $lengthPrefixBits, int $firstBits = 0): string
    {
        $huffmanLength = HuffmanCode::encodedLength($text);
        if ($huffmanLength < \strlen($text)) {
            return self::integer($huffmanLength, $lengthPrefixBits, $firstBits | (1 << $lengthPrefixBits))
                . HuffmanCode::encode($text);
        }

        return self::integer(\strlen($text), $lengthPrefixBits, $firstBits) . $text;
    }
}
