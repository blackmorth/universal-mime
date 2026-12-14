<?php

declare(strict_types=1);

namespace UniversalMime\Security\Dkim;

/**
 * Accès au DNS, à remplacer pour ajouter un cache ou un autre résolveur.
 */
interface TxtRecordResolver
{
    /**
     * @return ?list<string> textes trouvés, morceaux réunis ; vide si le nom n'existe pas,
     *                       null si le DNS n'a pas répondu
     */
    public function txtRecords(string $name): ?array;
}
