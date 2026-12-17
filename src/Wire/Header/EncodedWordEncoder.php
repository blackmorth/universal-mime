<?php

declare(strict_types=1);

namespace UniversalMime\Wire\Header;

use UniversalMime\Wire\Octets;
use UniversalMime\Attributes\RFC;

/**
 * Produces RFC 2047 encoded-words for the non-ASCII text of email headers.
 */
#[RFC([
    ['2047', 'MIME (Encoded-Word) Syntax and Character Sets'],
])]
final class EncodedWordEncoder
{
    /**
     * Text octets per encoded-word. The RFC limits a line holding them to 76:
     * 30 leaves room for the field name on the first line.
     */
    private const BYTES_PER_WORD = 30;

    /** A word to encode: non-ASCII, or already looking like an encoded-word. */
    private const WORD = '(?<![^ \t])(?=[^ \t]*(?:[\x80-\xFF]|=\?))[^ \t]++';

    /**
     * Encodes all the text given.
     */
    public static function encode(string $text): string
    {
        $characters = preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY);
        $charset = 'UTF-8';
        if ($characters === false) {
            $characters = str_split($text);
            $charset = 'unknown-8bit'; // RFC 1428: octets of unknown charset
        }

        // RFC 2047 §5: a multi-byte character must not be split across two words.
        // Cuts preferably fall after a space: readers that keep the space
        // between two encoded-words (against the RFC) then do not break a word.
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
            static fn(string $chunk): string => \sprintf('=?%s?B?%s?=', $charset, base64_encode($chunk)),
            $chunks,
        ));
    }

    /**
     * @param list<string> $characters
     * @return list<list<string>> the characters grouped by word, each word keeping the space that follows it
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
     * Encodes only the words that need it in free text (Subject…).
     * Adjacent words are encoded together, since the decoder drops the space between
     * two encoded-words.
     */
    public static function encodeText(string $text): string
    {
        return self::replace(
            '/' . self::WORD . '(?:[ \t]+' . self::WORD . ')*/',
            $text,
            self::encode(...),
        );
    }

    /**
     * Encodes the display names of an address list, never the addresses themselves
     * (RFC 2047 §5: forbidden in an addr-spec and in a quoted-string).
     */
    public static function encodeAddresses(string $addresses): string
    {
        // Words are split on space and tab only, as the decoder reads them (RFC 2047 §5): "\s"
        // would also split on a vertical tab and leave an encoded-word glued to it.
        // A quote never closed opens a quoted-string up to the end, kept as is:
        // encoding it without its quote would change how names split on rereading.
        preg_match_all(
            '/([^ \t\r\n<>(),;:"]*+)"((?:[^"\\\\]++|\\\\.)*+)("|$)([^ \t\r\n<>(),;:"]*+)|[^ \t\r\n<>(),;:"]++(?:[ \t]++[^ \t\r\n<>(),;:"]++)*+/s',
            $addresses,
            $matches,
            PREG_SET_ORDER | PREG_OFFSET_CAPTURE,
        );

        // The pieces of one name (atoms and quoted-strings separated only by blanks) are encoded
        // together as soon as one needs it: the decoder drops the blanks between two encoded-words,
        // and rereads the whole name as one, so encoding pieces apart would not survive a rewrite.
        $written = '';
        $end = 0;
        $name = [];
        foreach ($matches as $match) {
            [$token, $offset] = $match[0];
            $gap = substr($addresses, $end, $offset - $end);
            // Glued to the previous piece, an encoded word would no longer be a whole word.
            $text = $gap === '' && $end > 0
                ? null
                : self::displayText(array_map(static fn(array $group): string => $group[0], $match));
            if ($name !== [] && ($text === null || strspn($gap, " \t") !== \strlen($gap))) {
                $written .= self::writeName($name);
                $name = [];
            }
            if ($text === null) {
                $written .= $gap . $token;
            } else {
                $name[] = new DisplayNamePiece($gap, $token, $text);
            }
            $end = $offset + \strlen($token);
        }

        $written .= ($name === [] ? '' : self::writeName($name)) . substr($addresses, $end);

        // A malformed list (quote never closed, stray backslash…) can be cut into pieces that do
        // not read back as written. The encoding is then dropped: the octets stay as they are,
        // which rereads the same, rather than a name that changes on each rewrite.
        return $written === $addresses || EncodedWordDecoder::decodeAddresses($written) === $addresses
            ? $written
            : $addresses;
    }

    /**
     * @param non-empty-list<DisplayNamePiece> $pieces
     */
    private static function writeName(array $pieces): string
    {
        $needsEncoding = array_filter($pieces, static fn(DisplayNamePiece $piece): bool => Octets::hasEightBit($piece->token));
        if ($needsEncoding === []) {
            return implode('', array_map(static fn(DisplayNamePiece $piece): string => $piece->gap . $piece->token, $pieces));
        }

        $text = $pieces[0]->text;
        foreach (\array_slice($pieces, 1) as $piece) {
            $text .= $piece->gap . $piece->text;
        }

        return $pieces[0]->gap . self::encode($text);
    }

    /**
     * The text of a display-name piece, null for what can never be encoded: an address, or a
     * quoted-string glued to something else.
     *
     * @param array<int|string, string> $match a whole quoted-string with what is glued to it, or a run of atoms
     */
    private static function displayText(array $match): ?string
    {
        $token = $match[0];
        if (\count($match) === 1) {
            return str_contains($token, '@') ? null : $token;
        }

        // A display name is encoded whole, quoted or not: both forms denote the same name and
        // must be written the same way (stable rewrite). Followed by a domain ("x"@d) or glued
        // to a word (y"x", "x"y), an encoded word would no longer be a whole word (RFC 2047 §5).
        if ($match[1] !== '' || $match[3] === '' || $match[4] !== '') {
            return null;
        }

        return preg_replace('/\\\\(.)/s', '$1', $match[2]) ?? $token;
    }

    /**
     * @param callable(string): string $encode
     */
    private static function replace(string $pattern, string $text, callable $encode): string
    {
        return preg_replace_callback(
            $pattern,
            static fn(array $match): string => $encode($match[0]),
            $text,
        ) ?? $text;
    }
}
