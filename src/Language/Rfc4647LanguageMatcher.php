<?php

declare(strict_types=1);

namespace UniversalMime\Language;

use UniversalMime\Attributes\RFC;

/**
 * For each preference in order: exact match then truncated (lookup,
 * §3.4), failing that a tag more specific than the range ("en" finds "en-GB", §3.3.1).
 */
#[RFC([['4647', 'Matching of Language Tags']])]
final class Rfc4647LanguageMatcher implements LanguageMatcherInterface
{
    public function match(array $preferred, array $available): ?string
    {
        foreach ($preferred as $range) {
            $range = strtolower(trim($range));
            for ($truncated = $range; $truncated !== ''; $truncated = self::shorter($truncated)) {
                if (\in_array($truncated, $available, true)) {
                    return $truncated;
                }
            }
            foreach ($available as $tag) {
                if (str_starts_with($tag, "{$range}-")) {
                    return $tag;
                }
            }
        }

        return null;
    }

    /** §3.4: removes the last subtag, and a singleton left alone at the end. */
    private static function shorter(string $range): string
    {
        $cut = strrpos($range, '-');
        $range = $cut === false ? '' : substr($range, 0, $cut);

        return preg_match('/-[a-z0-9]$/D', $range) ? substr($range, 0, -2) : $range;
    }
}
