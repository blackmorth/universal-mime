<?php

declare(strict_types=1);

namespace UniversalMime\Report;

use UniversalMime\Model\Header;
use UniversalMime\Wire\Octets;

/**
 * Mise en forme des champs des avis de remise et de lecture.
 *
 * @internal
 */
final class ReportFields
{
    /**
     * Champ "type; valeur" (address-type, mta-name-type…) : "rfc822" ou "dns" par défaut,
     * "utf-8" pour une adresse internationalisée (RFC 6533 §3).
     */
    public static function typed(string $value, string $defaultType): string
    {
        if (preg_match('/^[A-Za-z0-9-]+\s*;/', $value)) {
            return $value;
        }
        if ($defaultType === 'rfc822' && Octets::hasEightBit($value)) {
            $defaultType = 'utf-8';
        }

        return "{$defaultType}; {$value}";
    }

    /**
     * Les champs fournis, dans l'ordre ; un champ optionnel absent est null.
     *
     * @return list<Header>
     */
    public static function present(?Header ...$fields): array
    {
        return array_values(array_filter($fields, static fn (?Header $field): bool => $field !== null));
    }

    /** Champ optionnel de date (RFC 3464 §2.2.5, §2.3.7) : format RFC 5322. */
    public static function date(string $name, ?\DateTimeInterface $date): ?Header
    {
        return $date === null ? null : new Header($name, $date->format(\DateTimeInterface::RFC2822));
    }

    /** Champ optionnel typé, null si la valeur manque. */
    public static function optionalTyped(string $name, ?string $value, string $defaultType): ?Header
    {
        return $value === null ? null : new Header($name, self::typed($value, $defaultType));
    }
}
