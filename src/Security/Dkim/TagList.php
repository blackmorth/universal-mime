<?php

declare(strict_types=1);

namespace UniversalMime\Security\Dkim;

use UniversalMime\Attributes\RFC;

/**
 * Liste "nom=valeur;" d'une signature ou d'une clé DKIM.
 *
 * @internal
 */
#[RFC([
    ['6376', 'DKIM Signatures (Tag=Value Lists, section 3.2)'],
])]
final class TagList
{
    /**
     * @param array<string, string> $tags
     */
    private function __construct(private readonly array $tags)
    {
    }

    /**
     * @return ?self null si la liste est mal formée ou nomme deux fois la même étiquette
     */
    public static function parse(string $text): ?self
    {
        $tags = [];
        foreach (explode(';', $text) as $specification) {
            $specification = trim($specification, " \t\r\n");
            if ($specification === '') {
                continue;
            }
            if (!preg_match('/^([A-Za-z][A-Za-z0-9_]*)[ \t\r\n]*=[ \t\r\n]*(.*)$/Ds', $specification, $match)
                || isset($tags[$match[1]])) {
                return null;
            }
            $tags[$match[1]] = $match[2];
        }

        return new self($tags);
    }

    public function get(string $name): ?string
    {
        return $this->tags[$name] ?? null;
    }

    /**
     * Valeur où les espaces et replis ne comptent pas, comme du base64.
     */
    public function compact(string $name): ?string
    {
        return isset($this->tags[$name]) ? (preg_replace('/[ \t\r\n]+/', '', $this->tags[$name]) ?? '') : null;
    }

    /**
     * @return ?list<string> éléments séparés par ":", en minuscules
     */
    public function items(string $name): ?array
    {
        $value = $this->compact($name);

        return $value === null ? null : explode(':', strtolower($value));
    }
}
