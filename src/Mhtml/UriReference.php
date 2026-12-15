<?php

declare(strict_types=1);

namespace UniversalMime\Mhtml;

use UniversalMime\Attributes\RFC;

/**
 * Résolution d'une référence relative contre une URI de base (RFC 3986 §5.2), sans
 * décoder les %XX : RFC 2557 §8.2 compare les URI octet par octet.
 *
 * @internal
 */
#[RFC([['3986', 'Uniform Resource Identifier: Reference Resolution (section 5.2)']])]
final class UriReference
{
    /** RFC 3986, annexe B. */
    private const PATTERN = '~^(?:([^:/?#]+):)?(?://([^/?#]*))?([^?#]*)(?:\?([^#]*))?(?:#(.*))?$~Ds';

    public static function isAbsolute(string $uri): bool
    {
        return (bool) preg_match('~^[A-Za-z][A-Za-z0-9+.-]*:~', $uri);
    }

    /** RFC 3986 §5.2.2 */
    public static function resolve(string $base, string $reference): string
    {
        [$scheme, $authority, $path, $query, $fragment] = self::split($reference);
        [$baseScheme, $baseAuthority, $basePath, $baseQuery] = self::split($base);

        if ($scheme !== null) {
            return self::join($scheme, $authority, self::removeDotSegments($path), $query, $fragment);
        }
        if ($authority !== null) {
            return self::join($baseScheme, $authority, self::removeDotSegments($path), $query, $fragment);
        }
        if ($path === '') {
            return self::join($baseScheme, $baseAuthority, $basePath, $query ?? $baseQuery, $fragment);
        }
        if (!str_starts_with($path, '/')) {
            $path = self::merge($baseAuthority, $basePath, $path);
        }

        return self::join($baseScheme, $baseAuthority, self::removeDotSegments($path), $query, $fragment);
    }

    /** @return array{?string, ?string, string, ?string, ?string} */
    private static function split(string $uri): array
    {
        preg_match(self::PATTERN, $uri, $m, \PREG_UNMATCHED_AS_NULL);

        return [$m[1] ?? null, $m[2] ?? null, $m[3] ?? '', $m[4] ?? null, $m[5] ?? null];
    }

    /** RFC 3986 §5.2.3 */
    private static function merge(?string $baseAuthority, string $basePath, string $path): string
    {
        if ($baseAuthority !== null && $basePath === '') {
            return "/{$path}";
        }
        $slash = strrpos($basePath, '/');

        return ($slash === false ? '' : substr($basePath, 0, $slash + 1)) . $path;
    }

    /** RFC 3986 §5.2.4 */
    private static function removeDotSegments(string $path): string
    {
        $output = [];
        foreach (explode("/", $path) as $segment) {
            if ($segment === '..') {
                if (\count($output) > 1 || ($output !== [] && $output[0] !== '')) {
                    array_pop($output);
                }
            } elseif ($segment !== '.') {
                $output[] = $segment;
            }
        }
        // "a/." et "a/.." finissent par un dossier : la barre finale reste.
        if (preg_match('~(?:^|/)\.{1,2}$~', $path)) {
            $output[] = '';
        }

        return implode('/', $output);
    }

    private static function join(?string $scheme, ?string $authority, string $path, ?string $query, ?string $fragment): string
    {
        return ($scheme === null ? '' : "{$scheme}:")
            . ($authority === null ? '' : "//{$authority}")
            . $path
            . ($query === null ? '' : "?{$query}")
            . ($fragment === null ? '' : "#{$fragment}");
    }
}
