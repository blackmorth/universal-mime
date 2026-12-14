<?php

declare(strict_types=1);

namespace UniversalMime\Security\Dkim;

use UniversalMime\Attributes\RFC;

/**
 * Met le texte dans la forme signée. "simple" ne tolère presque aucun changement en
 * chemin, "relaxed" ignore les espaces et les replis.
 *
 * @internal
 */
#[RFC([
    ['6376', 'DKIM Signatures (Canonicalization, section 3.4)'],
])]
enum Canonicalization: string
{
    case Simple = 'simple';
    case Relaxed = 'relaxed';

    /**
     * @param string $field header complet, sans son CRLF final
     */
    public function header(string $field): string
    {
        if ($this === self::Simple) {
            return $field;
        }

        [$name, $value] = explode(':', $field, 2) + [1 => ''];
        $value = preg_replace('/[ \t]+/', ' ', str_replace("\r\n", '', $value)) ?? '';

        return strtolower(rtrim($name)) . ':' . trim($value, ' ');
    }

    public function body(string $body): string
    {
        if ($this === self::Relaxed) {
            $body = preg_replace(['/(?<![ \t])[ \t]++(?=\r\n|\z)/', '/[ \t]++/'], ['', ' '], $body)
                ?? throw new \RuntimeException('Corps impossible à normaliser.');
        }

        // Les lignes vides finales ne comptent pas.
        $end = \strlen($body);
        while ($end >= 2 && $body[$end - 1] === "\n" && $body[$end - 2] === "\r") {
            $end -= 2;
        }
        $body = substr($body, 0, $end);

        // §3.4.3 et §3.4.4 : un corps vide vaut un CRLF en "simple", et rien en "relaxed".
        return $body === '' && $this === self::Relaxed ? '' : $body . "\r\n";
    }
}
