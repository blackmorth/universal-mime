<?php

declare(strict_types=1);

namespace UniversalMime\Text;

use UniversalMime\Attributes\RFC;

/**
 * Texte « format=flowed » (RFC 3676) : des paragraphes coupés en lignes courtes pour le
 * transport, qu'un lecteur recolle. Une ligne qui finit par une espace continue sur la
 * suivante ; les autres finissent un paragraphe.
 */
#[RFC([['3676', 'The Text/Plain Format and DelSp Parameters']])]
final class FlowedText
{
    /** RFC 3676 §4.2 : 78 au plus, 66 conseillé ; on reste entre les deux. */
    public const DEFAULT_WIDTH = 72;

    /** RFC 3676 §4.3 : séparateur de signature, toujours une coupure ferme. */
    private const SIGNATURE_SEPARATOR = '-- ';

    /**
     * Recolle les paragraphes. Les citations gardent leur profondeur sous la forme "> ".
     *
     * @param bool $deleteSpace paramètre DelSp=yes : l'espace finale n'appartient pas au texte (§4.2)
     */
    public static function unflow(string $text, bool $deleteSpace = false): string
    {
        $paragraphs = [];
        $current = null;
        $currentDepth = 0;

        foreach (self::lines($text) as $line) {
            $depth = strspn($line, '>');
            $line = substr($line, $depth);
            if (str_starts_with($line, ' ')) {
                $line = substr($line, 1); // §4.4 : espace de bourrage
            }
            $flowed = $line !== self::SIGNATURE_SEPARATOR && str_ends_with($line, ' ');
            if ($flowed && $deleteSpace) {
                $line = substr($line, 0, -1);
            }

            // §4.5 : une ligne souple suivie d'une autre profondeur de citation est traitée comme ferme.
            if ($current !== null && $depth === $currentDepth) {
                $current .= $line;
            } else {
                if ($current !== null) {
                    $paragraphs[] = self::quoted($current, $currentDepth);
                }
                $current = $line;
                $currentDepth = $depth;
            }
            if (!$flowed) {
                $paragraphs[] = self::quoted($current, $currentDepth);
                $current = null;
            }
        }
        if ($current !== null) {
            $paragraphs[] = self::quoted($current, $currentDepth);
        }

        return implode("\r\n", $paragraphs);
    }

    /**
     * Coupe chaque ligne du texte en lignes souples d'au plus $width caractères, aux espaces
     * (DelSp=no : on ne coupe jamais un mot). Un mot plus long que la largeur reste entier.
     */
    public static function flow(string $text, int $width = self::DEFAULT_WIDTH): string
    {
        $out = [];
        foreach (self::lines($text) as $paragraph) {
            // §4.2 : pas d'espace avant une coupure ferme, sauf le séparateur de signature.
            if ($paragraph !== self::SIGNATURE_SEPARATOR) {
                $paragraph = rtrim($paragraph, ' ');
            }
            foreach (self::wrap($paragraph, $width) as $line) {
                $out[] = self::stuffed($line);
            }
        }

        return implode("\r\n", $out);
    }

    /**
     * @return list<string> lignes souples (finies par une espace) puis la dernière, ferme
     */
    private static function wrap(string $paragraph, int $width): array
    {
        if ($paragraph === self::SIGNATURE_SEPARATOR || mb_strlen($paragraph) <= $width) {
            return [$paragraph];
        }

        $lines = [];
        $line = '';
        // Chaque morceau garde l'espace qui le suit : couper après elle laisse la marque souple.
        foreach (preg_split('/(?<= )/', $paragraph) ?: [] as $word) {
            if ($line !== '' && mb_strlen($line . rtrim($word, ' ')) > $width) {
                $lines[] = $line;
                $line = '';
            }
            $line .= $word;
        }
        $lines[] = $line;

        return $lines;
    }

    /** §4.4 : une ligne qui commence par une espace, ">" ou "From " reçoit une espace de bourrage. */
    private static function stuffed(string $line): string
    {
        return preg_match('/^(?: |>|From )/', $line) ? " {$line}" : $line;
    }

    private static function quoted(string $paragraph, int $depth): string
    {
        return $depth === 0 ? $paragraph : str_repeat('>', $depth) . ' ' . $paragraph;
    }

    /** @return list<string> */
    private static function lines(string $text): array
    {
        $text = preg_replace('/\r\n|\r|\n/', "\n", $text) ?? $text;

        return explode("\n", str_ends_with($text, "\n") ? substr($text, 0, -1) : $text);
    }
}
