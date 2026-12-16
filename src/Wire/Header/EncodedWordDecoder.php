<?php

declare(strict_types=1);

namespace UniversalMime\Wire\Header;

use UniversalMime\Attributes\RFC;

/**
 * Decodes RFC 2047 encoded-words in header values.
 */
#[RFC([
    ['2047', 'MIME (Encoded-Word) Syntax and Character Sets'],
])]
final class EncodedWordDecoder
{
    private const PATTERN = '/=\?(?<charset>[^?\s]+)\?(?<encoding>[bBqQ])\?(?<text>[^?]*)\?=/';

    public static function decode(string $value): string
    {
        // Almost every value holds no encoded-word: skip the regular expressions.
        if (!str_contains($value, '=?')) {
            return $value;
        }

        return self::replaceWords($value, static fn (string $text): string => $text);
    }

    /**
     * Decodes the names of an address list. A name holding a special character
     * (RFC 5322 §3.2.3: comma, "<", dot…) is quoted: left bare, it
     * would be read as another address, or rewritten differently.
     */
    public static function decodeAddresses(string $value): string
    {
        if (!str_contains($value, '=?')) {
            return $value;
        }
        $quote = static fn (string $text): string => '"' . addcslashes($text, '"\\') . '"';
        $quoteIfNeeded = static fn (string $text): string => preg_match('/[()<>\[\]:;@\\\\,."]/', $text) ? $quote($text) : $text;

        return preg_replace_callback(
            '/"(?:[^"\\\\]++|\\\\.)*+"|[^"]++/s',
            static function (array $match) use ($quote, $quoteIfNeeded): string {
                if ($match[0][0] !== '"') {
                    return self::replaceWords($match[0], $quoteIfNeeded, wholeWordsOnly: true);
                }

                // Forbidden by RFC 2047 §5, but common: an encoded-word inside quotes.
                return str_contains($match[0], '=?')
                    ? $quote(self::decode(preg_replace('/\\\\(.)/s', '$1', substr($match[0], 1, -1)) ?? ''))
                    : $match[0];
            },
            $value
        ) ?? $value;
    }

    /**
     * @param callable(string): string $present receives the text of a run of adjacent encoded-words
     * @param bool $wholeWordsOnly RFC 2047 §5 (3): in a phrase, an encoded-word is a whole
     *                             word; glued to other characters, it stays text. Free
     *                             text keeps the tolerance ("Re:=?…" is common).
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

        // Adjacent words of the same charset are converted together: many agents
        // split a multi-byte character (GB2312, ISO-2022-JP…) across two words.
        $pendingBytes = null;
        $pendingCharset = '';

        foreach ($words as $word) {
            [$raw, $offset] = $word[0];
            $between = substr($value, $position, $offset - $position);
            $position = $offset + \strlen($raw);

            // RFC 2231 §5: the charset may be followed by a language ("utf-8*fr").
            $charset = strtolower(explode('*', $word['charset'][0], 2)[0]);
            $bytes = self::bytes($word['encoding'][0], $word['text'][0]);

            $followsWord = $pendingBytes !== null && trim($between) === '';
            if ($followsWord && $bytes !== null && $charset === $pendingCharset) {
                $pendingBytes .= $bytes;
                continue;
            }

            $run .= Charset::toUtf8($pendingBytes ?? '', $pendingCharset);

            // The space between two encoded-words is not part of the text.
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

    /** Bounded by spaces, special characters (RFC 5322 §3.2.3) or the ends of the value. */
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
