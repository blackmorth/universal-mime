<?php

declare(strict_types=1);

namespace UniversalMime\Text;

use UniversalMime\Attributes\RFC;

/**
 * "format=flowed" text (RFC 3676): paragraphs cut into short lines for
 * transport, which a reader joins back. A line ending with a space continues on the
 * next one; the others end a paragraph.
 */
#[RFC([['3676', 'The Text/Plain Format and DelSp Parameters']])]
final class FlowedText
{
    /** RFC 3676 §4.2: 78 at most, 66 recommended; we stay in between. */
    public const DEFAULT_WIDTH = 72;

    /** RFC 3676 §4.3: signature separator, always a hard break. */
    private const SIGNATURE_SEPARATOR = '-- ';

    /**
     * Joins the paragraphs back. Quotes keep their depth as "> ".
     *
     * @param bool $deleteSpace DelSp=yes parameter: the trailing space is not part of the text (§4.2)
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

            // §4.5: a soft line followed by another quote depth is treated as hard.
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
     * Cuts each line of the text into soft lines of at most $width characters, at spaces
     * (DelSp=no: a word is never cut). A word longer than the width stays whole.
     */
    public static function flow(string $text, int $width = self::DEFAULT_WIDTH): string
    {
        $out = [];
        foreach (self::lines($text) as $paragraph) {
            // §4.2: no space before a hard break, except for the signature separator.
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
     * @return list<string> soft lines (ending with a space) then the last, hard one
     */
    private static function wrap(string $paragraph, int $width): array
    {
        if ($paragraph === self::SIGNATURE_SEPARATOR || mb_strlen($paragraph) <= $width) {
            return [$paragraph];
        }

        $lines = [];
        $line = '';
        // Each piece keeps the space that follows it: cutting after it leaves the soft mark.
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

    /** §4.4: a line starting with a space, ">" or "From " gets a stuffing space. */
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
