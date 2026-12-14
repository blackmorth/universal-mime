<?php

declare(strict_types=1);

namespace UniversalMime\Http\Compression;

use UniversalMime\Model\Header;

/**
 * @internal
 */
final class StaticLookup
{
    /** Valeurs secrètes : un relais ne doit pas les mettre dans une table partagée. */
    private const SENSITIVE = ['authorization', 'proxy-authorization', 'cookie', 'set-cookie'];

    /**
     * @param array<int, array{string, string}> $entries
     * @return array{?int, ?int} index du champ exact, index du premier champ de même nom
     */
    public static function find(array $entries, Header $field): array
    {
        $sameName = null;
        foreach ($entries as $index => [$name, $value]) {
            if ($name !== $field->name) {
                continue;
            }
            if ($value === $field->value) {
                return [$index, $index];
            }
            $sameName ??= $index;
        }

        return [null, $sameName];
    }

    public static function isSensitive(Header $field): bool
    {
        return \in_array($field->name, self::SENSITIVE, true);
    }
}
