<?php

declare(strict_types=1);

namespace UniversalMime\Wire;

/**
 * Questions sur les octets d'une chaîne, posées partout où le choix d'un encodage en dépend.
 */
final class Octets
{
    /** Un octet ≥ 0x80 : UTF-8 ou autre charset, à encoder pour un transport 7 bits. */
    public static function hasEightBit(string $value): bool
    {
        return (bool) preg_match('/[\x80-\xFF]/', $value);
    }

    /** RFC 2045 §2.7 : ni octet nul ni octet ≥ 0x80 (la longueur des lignes n'est pas vérifiée). */
    public static function isSevenBit(string $value): bool
    {
        return !preg_match('/[^\x01-\x7F]/', $value);
    }
}
