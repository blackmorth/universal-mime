<?php

declare(strict_types=1);

namespace UniversalMime\Wire\Header;

use UniversalMime\Wire\Octets;
use UniversalMime\Attributes\RFC;

/**
 * Produit des encoded-words RFC 2047 pour le texte non ASCII des headers d'email.
 */
#[RFC([
    ['2047', 'MIME (Encoded-Word) Syntax and Character Sets'],
])]
final class EncodedWordEncoder
{
    /**
     * Octets de texte par encoded-word. La RFC limite à 76 une ligne qui en contient :
     * 30 laisse la place du nom du champ sur la première ligne.
     */
    private const BYTES_PER_WORD = 30;

    /** Un mot à encoder : non ASCII, ou ressemblant déjà à un encoded-word. */
    private const WORD = '(?<![^ \t])(?=[^ \t]*(?:[\x80-\xFF]|=\?))[^ \t]++';

    /**
     * Encode tout le texte reçu.
     */
    public static function encode(string $text): string
    {
        $characters = preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY);
        $charset = 'UTF-8';
        if ($characters === false) {
            $characters = str_split($text);
            $charset = 'unknown-8bit'; // RFC 1428 : octets de charset inconnu
        }

        // RFC 2047 §5 : un caractère multi-octets ne doit pas être coupé entre deux mots.
        // Les coupures tombent de préférence après une espace : des lecteurs qui gardent
        // l'espace entre deux encoded-words (contre la RFC) ne cassent alors pas un mot.
        $chunks = [''];
        foreach (self::words($characters) as $word) {
            $last = \count($chunks) - 1;
            $text = implode('', $word);
            if (\strlen($chunks[$last] . $text) <= self::BYTES_PER_WORD) {
                $chunks[$last] .= $text;
                continue;
            }
            if (\strlen($text) <= self::BYTES_PER_WORD) {
                $chunks[] = $text;
                continue;
            }
            foreach ($word as $character) {
                $last = \count($chunks) - 1;
                if ($chunks[$last] !== '' && \strlen($chunks[$last]) + \strlen($character) > self::BYTES_PER_WORD) {
                    $chunks[] = '';
                    $last++;
                }
                $chunks[$last] .= $character;
            }
        }

        return implode(' ', array_map(
            static fn (string $chunk): string => \sprintf('=?%s?B?%s?=', $charset, base64_encode($chunk)),
            $chunks
        ));
    }

    /**
     * @param list<string> $characters
     * @return list<list<string>> les caractères groupés par mot, chaque mot gardant l'espace qui le suit
     */
    private static function words(array $characters): array
    {
        $words = [[]];
        foreach ($characters as $character) {
            $words[\count($words) - 1][] = $character;
            if ($character === ' ') {
                $words[] = [];
            }
        }

        return $words;
    }

    /**
     * Encode seulement les mots qui en ont besoin dans un texte libre (Subject…).
     * Des mots voisins sont encodés ensemble, car le décodeur supprime l'espace entre
     * deux encoded-words.
     */
    public static function encodeText(string $text): string
    {
        return self::replace(
            '/' . self::WORD . '(?:[ \t]+' . self::WORD . ')*/',
            $text,
            self::encode(...)
        );
    }

    /**
     * Encode les noms affichés d'une liste d'adresses, jamais les adresses elles-mêmes
     * (RFC 2047 §5 : interdit dans un addr-spec et dans une quoted-string).
     */
    public static function encodeAddresses(string $addresses): string
    {
        // Un guillemet jamais refermé ouvre une quoted-string jusqu'à la fin, gardée telle quelle :
        // l'encoder sans son guillemet changerait le découpage des noms à la relecture.
        return preg_replace_callback(
            '/([^\s<>(),;:"]*+)"((?:[^"\\\\]++|\\\\.)*+)("|$)([^\s<>(),;:"]*+)|[^\s<>(),;:"]++(?:[ \t]++[^\s<>(),;:"]++)*+/s',
            static function (array $match): string {
                $token = $match[0];
                if (!Octets::hasEightBit($token) || ($token[0] !== '"' && str_contains($token, '@'))) {
                    return $token;
                }
                // Un nom affiché s'encode en entier, avec ou sans guillemets : les deux formes
                // désignent le même nom et doivent s'écrire pareil (réécriture stable).
                if (\count($match) === 1) {
                    return self::encode($token);
                }
                // Suivi d'un domaine ("x"@d) ou collé à un mot (y"x", "x"y), un mot encodé ne serait
                // plus un mot entier (RFC 2047 §5) : on laisse tel quel.
                if ($match[1] !== '' || $match[3] === '' || $match[4] !== '') {
                    return $token;
                }

                return self::encode(preg_replace('/\\\\(.)/s', '$1', $match[2]) ?? $token);
            },
            $addresses
        ) ?? $addresses;
    }

    /**
     * @param callable(string): string $encode
     */
    private static function replace(string $pattern, string $text, callable $encode): string
    {
        return preg_replace_callback(
            $pattern,
            static fn (array $match): string => $encode($match[0]),
            $text
        ) ?? $text;
    }
}
