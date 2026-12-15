<?php

declare(strict_types=1);

namespace UniversalMime\Wire\Header;

use UniversalMime\Attributes\RFC;

#[RFC([
    ['5322', 'Header Field Syntax, Folding and Unfolding'],
])]
final class HeaderCodec
{
    /**
     * Unfolding RFC 5322:
     *   obs-fold = CRLF *( WSP )
     * On recolle les lignes continuées en remplaçant le CRLF + WSP par un espace simple.
     *
     * @param RawHeaderLine[] $lines
     */
    public function unfold(array $lines): string
    {
        if (\count($lines) === 0) {
            return '';
        }

        // On prend la première ligne sans CRLF
        $buffer = $lines[0]->withoutCrlf();

        // On traite les lignes suivantes (continuations)
        $count = \count($lines);
        for ($i = 1; $i < $count; $i++) {
            $line = $lines[$i];

            if ($line->isContinuation()) {
                // CRLF + WSP devient un espace ; WSP = espace et tabulation seulement (un tab vertical reste dans la valeur).
                $buffer .= ' ' . ltrim($line->withoutCrlf(), " \t");
            } else {
                // Si on tombe sur une ligne non continuation => erreur logique
                // mais on ne jette pas d'exception ici, le parser gère
                $buffer .= ' ' . $line->withoutCrlf();
            }
        }

        return $buffer;
    }

    /**
     * Split name:value selon RFC 5322.
     *
     * - Le premier ":" sépare le nom et la valeur.
     * - Tout avant ":" doit être un field-name valide (ASCII, pas d'espace).
     * - La value peut contenir des ":" validement.
     *
     * @return array{name:string, value:string}
     */
    public function splitField(string $unfolded): array
    {
        $pos = strpos($unfolded, ':');

        if ($pos === false) {
            // Pas de ":", ligne invalide mais on la laisse brute
            return [
                'name' => $unfolded,
                'value' => '',
            ];
        }

        $name = substr($unfolded, 0, $pos);
        $value = substr($unfolded, $pos + 1);

        // Le WSP (espace, tabulation) qui suit le ":" ne fait pas partie de la valeur.
        $value = ltrim($value, " \t");

        return [
            'name' => $name,
            'value' => $value,
        ];
    }

    /**
     * Replie un champ sur plusieurs lignes, sans CRLF final (RFC 5322 §2.2.3).
     * On ne coupe qu'à un espace isolé, pour que unfold() rende exactement la valeur
     * d'origine. Un mot plus long que la limite reste entier.
     */
    public function fold(string $field, int $maxLength = 76): string
    {
        $words = preg_split('/(?<![ \t]) (?![ \t]|$)/D', $field) ?: [$field];

        // Le nom et le premier mot restent ensemble : une ligne "Subject:" seule est
        // légale mais mal lue par de vieux agents.
        $line = implode(' ', array_splice($words, 0, 2));
        $lines = [];

        foreach ($words as $word) {
            if (\strlen($line) + 1 + \strlen($word) > $maxLength) {
                $lines[] = $line;
                $line = $word;
                continue;
            }
            $line .= ' ' . $word;
        }
        $lines[] = $line;

        return implode("\r\n ", $lines);
    }
}
