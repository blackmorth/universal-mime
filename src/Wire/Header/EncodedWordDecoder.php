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
        if (!preg_match_all(self::PATTERN, $value, $words, PREG_OFFSET_CAPTURE | PREG_SET_ORDER)) {
            return $value;
        }

        $result = '';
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

            $result .= Charset::toUtf8($pendingBytes ?? '', $pendingCharset);

            // L'espace entre deux encoded-words ne fait pas partie du texte.
            if (!$followsWord || $bytes === null) {
                $result .= $between;
            }
            if ($bytes === null) {
                $result .= $raw;
            }

            $pendingBytes = $bytes;
            $pendingCharset = $charset;
        }

        return $result . Charset::toUtf8($pendingBytes ?? '', $pendingCharset) . substr($value, $position);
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
