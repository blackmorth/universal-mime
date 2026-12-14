<?php

declare(strict_types=1);

namespace UniversalMime\Model;

final class HeaderValueTokenizer
{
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

            return [$parts[0], \array_slice($parts, 1)];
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

        $main = $parts[0];
        $paramStrings = \array_slice($parts, 1);

        return [$main, $paramStrings];
    }

    /**
     * Retire un commentaire RFC 5322 final : 'charset=us-ascii (Plain text)'.
     * Seulement s'il est séparé par un espace, car 'filename=photo(1).jpg' sans
     * guillemets est courant et n'est pas un commentaire.
     */
    private static function withoutTrailingComment(string $part): string
    {
        if (!str_ends_with($part, ')')) {
            return $part;
        }

        return preg_replace('/(?:^|(?<![ \t])[ \t]+)\([^()"]*\)$/D', '', $part) ?? $part;
    }
}
