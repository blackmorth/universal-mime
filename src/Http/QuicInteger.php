<?php

declare(strict_types=1);

namespace UniversalMime\Http;

use UniversalMime\Attributes\RFC;

/**
 * Integer of 1, 2, 4 or 8 octets; the first two bits give the size.
 *
 * @internal
 */
#[RFC([
    ['9000', 'QUIC: Variable-Length Integer Encoding (section 16)'],
])]
final class QuicInteger
{
    /**
     * @return ?array{int, int} value and number of octets read, or null if some are missing
     */
    public static function read(string $bytes, int $offset): ?array
    {
        if ($offset >= \strlen($bytes)) {
            return null;
        }

        $first = \ord($bytes[$offset]);
        $length = 1 << ($first >> 6);
        if ($offset + $length > \strlen($bytes)) {
            return null;
        }

        $value = $first & 0x3F;
        for ($i = 1; $i < $length; $i++) {
            $value = ($value << 8) | \ord($bytes[$offset + $i]);
        }

        return [$value, $length];
    }

    public static function write(int $value): string
    {
        return match (true) {
            $value < 1 << 6 => pack('C', $value),
            $value < 1 << 14 => pack('n', $value | 0x4000),
            $value < 1 << 30 => pack('N', $value | 0x80000000),
            default => pack('J', $value | (3 << 62)),
        };
    }
}
