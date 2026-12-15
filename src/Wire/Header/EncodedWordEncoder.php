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
        $chunks = [''];
        foreach ($characters as $character) {
            $last = \count($chunks) - 1;
            if (\strlen($chunks[$last]) + \strlen($character) > self::BYTES_PER_WORD) {
                $chunks[] = $character;
                continue;
            }
            $chunks[$last] .= $character;
        }

        return implode(' ', array_map(
            static fn (string $chunk): string => \sprintf('=?%s?B?%s?=', $charset, base64_encode($chunk)),
            $chunks
        ));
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
        return self::replace(
            '/"(?:[^"\\\\]++|\\\\.)*+"@?|[^\s<>(),;:"]++(?:[ \t]++[^\s<>(),;:"]++)*+/s',
            $addresses,
            static function (string $token): string {
                if (!Octets::hasEightBit($token) || ($token[0] !== '"' && str_contains($token, '@'))) {
                    return $token;
                }
                if ($token[0] !== '"') {
                    return self::encodeText($token);
                }
                if (str_ends_with($token, '@')) {
                    return $token;
                }

                return self::encode(preg_replace('/\\\\(.)/s', '$1', substr($token, 1, -1)) ?? $token);
            }
        );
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
