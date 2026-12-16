<?php

declare(strict_types=1);

namespace UniversalMime\Sip;

/**
 * Splits a header value on a separator that is not inside a quoted string or angle brackets:
 * `"Smith, Bob" <sip:bob@b.com;lr>, <sip:p.com>` holds two addresses.
 *
 * @internal
 */
final class ValueSplitter
{
    /**
     * @return list<string> the pieces, trimmed, empty ones left out
     */
    public static function split(string $value, string $separator): array
    {
        $pieces = [];
        $piece = '';
        $inQuotes = false;
        $inBrackets = false;
        $length = \strlen($value);

        for ($i = 0; $i < $length; $i++) {
            $character = $value[$i];
            if ($inQuotes && $character === '\\' && $i + 1 < $length) {
                $piece .= $character . $value[++$i];
                continue;
            }
            if ($character === '"') {
                $inQuotes = !$inQuotes;
            } elseif (!$inQuotes && $character === '<') {
                $inBrackets = true;
            } elseif (!$inQuotes && $character === '>') {
                $inBrackets = false;
            } elseif (!$inQuotes && !$inBrackets && $character === $separator) {
                $pieces[] = $piece;
                $piece = '';
                continue;
            }
            $piece .= $character;
        }
        $pieces[] = $piece;

        return array_values(array_filter(array_map(trim(...), $pieces), static fn(string $piece): bool => $piece !== ''));
    }
}
