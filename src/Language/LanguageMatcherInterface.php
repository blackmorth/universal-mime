<?php

declare(strict_types=1);

namespace UniversalMime\Language;

/**
 * Picks, among available language tags, the one that best serves the
 * preferences (Accept-Language, user setting…). Replace it to plug in
 * a framework's negotiation.
 */
interface LanguageMatcherInterface
{
    /**
     * @param list<string> $preferred language ranges, in order of preference ("fr-BE", "en")
     * @param list<string> $available offered tags, lowercase
     * @return ?string the chosen tag, as it appears in $available
     */
    public function match(array $preferred, array $available): ?string;
}
