<?php

declare(strict_types=1);

namespace UniversalMime\Security\Dkim;

/**
 * DNS access, to replace to add a cache or another resolver.
 */
interface TxtRecordResolver
{
    /**
     * @return ?list<string> texts found, pieces joined; empty if the name does not exist,
     *                       null if DNS did not answer
     */
    public function txtRecords(string $name): ?array;
}
