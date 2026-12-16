<?php

declare(strict_types=1);

namespace UniversalMime\Model;

final class HeaderValueTokenizer
{
    /** A complete parameter (token or quoted value), spaces, then "name=". */
    private const GLUED_PARAMETERS = '/^([^=\s]+=(?:"(?:[^"\\\\]|\\\\.)*+"|[^\s"]+))[ \t]+([A-Za-z0-9!#$%&\'+.^_`{|}~-]+(?:\*\d*)?\*?=.*)$/Ds';

    /**
     * @return array{0:string,1:string[]}
     */
    public static function splitMainAndParameters(string $value): array
    {
        if (!str_contains($value, '"')) {
            $parts = array_map(
                static fn (string $part): string => self::withoutTrailingComment(trim($part)),
                explode(';', $value)
            );

            return [$parts[0], self::withMissingSemicolons(\array_slice($parts, 1))];
        }

        $parts = [];
        $buffer = '';
        $inQuotes = false;
        $escaped = false;
        $length = \strlen($value);

        for ($i = 0; $i < $length; $i++) {
            $char = $value[$i];

            if ($escaped) {
                $buffer .= $char;
                $escaped = false;
                continue;
            }

            if ($inQuotes && $char === '\\') {
                $buffer .= $char;
                $escaped = true;
                continue;
            }

            if ($char === '"') {
                $inQuotes = !$inQuotes;
                $buffer .= $char;
                continue;
            }

            if ($char === ';' && !$inQuotes) {
                $parts[] = self::withoutTrailingComment(trim($buffer));
                $buffer = '';
                continue;
            }

            $buffer .= $char;
        }

        if ($buffer !== '') {
            $parts[] = self::withoutTrailingComment(trim($buffer));
        }

        return [$parts[0], self::withMissingSemicolons(\array_slice($parts, 1))];
    }

    /**
     * Separates parameters glued without ";", as in example 5.1 of RFC 2387:
     * 'boundary=example-1 start="<…>"'. Otherwise the boundary would swallow the rest and the
     * parts would be lost. Only if what follows the space has the form "name=".
     *
     * @param string[] $parameters
     * @return string[]
     */
    private static function withMissingSemicolons(array $parameters): array
    {
        $separated = [];
        foreach ($parameters as $parameter) {
            while (preg_match(self::GLUED_PARAMETERS, $parameter, $match)) {
                $separated[] = $match[1];
                $parameter = $match[2];
            }
            $separated[] = $parameter;
        }

        return $separated;
    }

    /**
     * Removes a trailing RFC 5322 comment: 'charset=us-ascii (Plain text)'.
     * Only if separated by a space, since an unquoted 'filename=photo(1).jpg'
     * is common and is not a comment.
     */
    private static function withoutTrailingComment(string $part): string
    {
        if (!str_ends_with($part, ')')) {
            return $part;
        }

        return preg_replace('/(?:^|(?<![ \t])[ \t]+)\([^()"]*\)$/D', '', $part) ?? $part;
    }
}
