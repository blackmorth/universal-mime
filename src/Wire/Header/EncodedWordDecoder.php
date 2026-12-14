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
    public static function decode(string $value): string
    {
        $pattern = '/=\\?([^?\\s]+)\\?([bBqQ])\\?([^?]*)\\?=/';

        if (!preg_match_all($pattern, $value, $matches, PREG_OFFSET_CAPTURE)) {
            return $value;
        }

        $result = '';
        $lastPos = 0;
        $previousWasEncoded = false;
        $matchCount = count($matches[0]);

        for ($i = 0; $i < $matchCount; $i++) {
            $fullMatch = $matches[0][$i][0];
            $offset = $matches[0][$i][1];
            $between = substr($value, $lastPos, $offset - $lastPos);

            if (!$previousWasEncoded || trim($between) !== '') {
                $result .= $between;
            }

            $charset = $matches[1][$i][0];
            $encoding = $matches[2][$i][0];
            $encodedText = $matches[3][$i][0];

            $decoded = self::decodeEncodedWord($charset, $encoding, $encodedText);
            if ($decoded === null && $previousWasEncoded && trim($between) === '') {
                // Le mot reste tel quel : l'espace qui le précède redevient du texte.
                $result .= $between;
            }
            $result .= $decoded ?? $fullMatch;

            $lastPos = $offset + strlen($fullMatch);
            $previousWasEncoded = $decoded !== null;
        }

        $tail = substr($value, $lastPos);
        if (!$previousWasEncoded || trim($tail) !== '') {
            $result .= $tail;
        }

        return $result;
    }

    private static function decodeEncodedWord(string $charset, string $encoding, string $encodedText): ?string
    {
        $encoding = strtolower($encoding);
        $decoded = null;

        if ($encoding === 'b') {
            $decoded = base64_decode($encodedText, true);
        } elseif ($encoding === 'q') {
            $decoded = quoted_printable_decode(str_replace('_', ' ', $encodedText));
        }

        if ($decoded === false || $decoded === null) {
            return null;
        }

        // RFC 2231 §5 : le charset peut être suivi d'une langue ("utf-8*fr").
        return Charset::toUtf8($decoded, explode('*', $charset, 2)[0]);
    }
}
