<?php

declare(strict_types=1);

namespace UniversalMime\Security\Dkim;

use UniversalMime\Attributes\RFC;

/**
 * "name=value;" list of a DKIM signature or key.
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
     * @return ?self null if the list is malformed or names the same tag twice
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
     * Value where spaces and folding do not count, like base64.
     */
    public function compact(string $name): ?string
    {
        return isset($this->tags[$name]) ? (preg_replace('/[ \t\r\n]+/', '', $this->tags[$name]) ?? '') : null;
    }

    /**
     * @return ?list<string> elements separated by ":", lowercase
     */
    public function items(string $name): ?array
    {
        $value = $this->compact($name);

        return $value === null ? null : explode(':', strtolower($value));
    }
}
