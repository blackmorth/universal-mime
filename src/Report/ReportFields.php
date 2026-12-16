<?php

declare(strict_types=1);

namespace UniversalMime\Report;

use UniversalMime\Model\Header;
use UniversalMime\Wire\Octets;

/**
 * Formatting of the fields of delivery and read reports.
 *
 * @internal
 */
final class ReportFields
{
    /**
     * "type; value" field (address-type, mta-name-type…): "rfc822" or "dns" by default,
     * "utf-8" for an internationalised address (RFC 6533 §3).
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
     * The fields given, in order; a missing optional field is null.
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

    /** Typed optional field, null if the value is missing. */
    public static function optionalTyped(string $name, ?string $value, string $defaultType): ?Header
    {
        return $value === null ? null : new Header($name, self::typed($value, $defaultType));
    }
}
