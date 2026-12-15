<?php

declare(strict_types=1);

namespace UniversalMime\Language;

/**
 * Choisit, parmi des étiquettes de langue disponibles, celle qui sert le mieux des
 * préférences (Accept-Language, réglage de l'utilisateur…). À remplacer pour brancher
 * la négociation d'un framework.
 */
interface LanguageMatcherInterface
{
    /**
     * @param list<string> $preferred plages de langue, par ordre de préférence ("fr-BE", "en")
     * @param list<string> $available étiquettes proposées, en minuscules
     * @return ?string l'étiquette retenue, telle qu'elle figure dans $available
     */
    public function match(array $preferred, array $available): ?string;
}
