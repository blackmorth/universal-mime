<?php

declare(strict_types=1);

namespace UniversalMime\Http;

use UniversalMime\Attributes\RFC;

/**
 * Entier de 1, 2, 4 ou 8 octets ; les deux premiers bits donnent la taille.
 *
 * @internal
 */
#[RFC([
    ['9000', 'QUIC: Variable-Length Integer Encoding (section 16)'],
])]
final class QuicInteger
{
    /**
     * @return ?array{int, int} valeur et nombre d'octets lus, ou null s'il en manque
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
