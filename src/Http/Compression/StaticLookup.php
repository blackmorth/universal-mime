<?php

declare(strict_types=1);

namespace UniversalMime\Http\Compression;

use UniversalMime\Model\Header;

/**
 * @internal
 */
final class StaticLookup
{
    /** Secret values: a relay must not put them in a shared table. */
    private const SENSITIVE = ['authorization', 'proxy-authorization', 'cookie', 'set-cookie'];

    /**
     * @param array<int, array{string, string}> $entries
     * @return array{?int, ?int} index of the exact field, index of the first field with the same name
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
