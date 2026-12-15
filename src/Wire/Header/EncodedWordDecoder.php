<?php

declare(strict_types=1);

namespace UniversalMime\Wire\Header;

use UniversalMime\Attributes\RFC;

/**
 * Décode les encoded-words RFC 2047 dans les valeurs de headers.
 */
#[RFC([
    ['2047', 'MIME (Encoded-Word) Syntax and Character Sets'],
])]
final class EncodedWordDecoder
{
    private const PATTERN = '/=\?(?<charset>[^?\s]+)\?(?<encoding>[bBqQ])\?(?<text>[^?]*)\?=/';

    public static function decode(string $value): string
    {
        return self::replaceWords($value, static fn (string $text): string => $text);
    }

    /**
     * Décode les noms d'une liste d'adresses. Un nom qui contient un caractère spécial
     * (RFC 5322 §3.2.3 : virgule, "<", point…) est mis entre guillemets : laissé nu, il
     * serait lu comme une autre adresse, ou réécrit autrement.
     */
    public static function decodeAddresses(string $value): string
    {
        $quote = static fn (string $text): string => '"' . addcslashes($text, '"\\') . '"';
        $quoteIfNeeded = static fn (string $text): string => preg_match('/[()<>\[\]:;@\\\\,."]/', $text) ? $quote($text) : $text;

        return preg_replace_callback(
            '/"(?:[^"\\\\]++|\\\\.)*+"|[^"]++/s',
            static function (array $match) use ($quote, $quoteIfNeeded): string {
                if ($match[0][0] !== '"') {
                    return self::replaceWords($match[0], $quoteIfNeeded, wholeWordsOnly: true);
                }

                // Interdit par la RFC 2047 §5, mais courant : un encoded-word entre guillemets.
                return str_contains($match[0], '=?')
                    ? $quote(self::decode(preg_replace('/\\\\(.)/s', '$1', substr($match[0], 1, -1)) ?? ''))
                    : $match[0];
            },
            $value
        ) ?? $value;
    }

    /**
     * @param callable(string): string $present reçoit le texte d'une suite d'encoded-words voisins
     * @param bool $wholeWordsOnly RFC 2047 §5 (3) : dans une phrase, un encoded-word est un mot
     *                             entier ; collé à d'autres caractères, il reste du texte. Le texte
     *                             libre garde la tolérance (« Re:=?… » est courant).
     */
    private static function replaceWords(string $value, callable $present, bool $wholeWordsOnly = false): string
    {
        if (!preg_match_all(self::PATTERN, $value, $words, PREG_OFFSET_CAPTURE | PREG_SET_ORDER)) {
            return $value;
        }
        if ($wholeWordsOnly) {
            $words = array_filter($words, static fn (array $word): bool => self::standsAlone($value, $word[0][1], \strlen($word[0][0])));
        }

        $result = '';
        $run = '';
        $position = 0;

        // Des mots voisins de même charset sont convertis ensemble : beaucoup d'agents
        // coupent un caractère multi-octets (GB2312, ISO-2022-JP…) entre deux mots.
        $pendingBytes = null;
        $pendingCharset = '';

        foreach ($words as $word) {
            [$raw, $offset] = $word[0];
            $between = substr($value, $position, $offset - $position);
            $position = $offset + \strlen($raw);

            // RFC 2231 §5 : le charset peut être suivi d'une langue ("utf-8*fr").
            $charset = strtolower(explode('*', $word['charset'][0], 2)[0]);
            $bytes = self::bytes($word['encoding'][0], $word['text'][0]);

            $followsWord = $pendingBytes !== null && trim($between) === '';
            if ($followsWord && $bytes !== null && $charset === $pendingCharset) {
                $pendingBytes .= $bytes;
                continue;
            }

            $run .= Charset::toUtf8($pendingBytes ?? '', $pendingCharset);

            // L'espace entre deux encoded-words ne fait pas partie du texte.
            if (!$followsWord || $bytes === null) {
                $result .= ($run === '' ? '' : $present($run)) . $between;
                $run = '';
            }
            if ($bytes === null) {
                $result .= $raw;
            }

            $pendingBytes = $bytes;
            $pendingCharset = $charset;
        }

        $run .= Charset::toUtf8($pendingBytes ?? '', $pendingCharset);

        return $result . ($run === '' ? '' : $present($run)) . substr($value, $position);
    }

    /** Bordé d'espaces, de caractères spéciaux (RFC 5322 §3.2.3) ou des limites de la valeur. */
    private static function standsAlone(string $value, int $offset, int $length): bool
    {
        $isBoundary = static fn (string $character): bool => $character === '' || strpbrk($character, " \t\r\n()<>[]:;@\\,\"") !== false;

        return $isBoundary(substr($value, $offset - 1, $offset > 0 ? 1 : 0)) && $isBoundary(substr($value, $offset + $length, 1));
    }

    private static function bytes(string $encoding, string $text): ?string
    {
        if (strtolower($encoding) === 'q') {
            return quoted_printable_decode(str_replace('_', ' ', $text));
        }

        $bytes = base64_decode($text, true);

        return $bytes === false ? null : $bytes;
    }
}
