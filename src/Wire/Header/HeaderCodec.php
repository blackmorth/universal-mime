<?php

declare(strict_types=1);

namespace UniversalMime\Wire\Header;

use UniversalMime\Attributes\RFC;
use UniversalMime\Wire\Line;

#[RFC([
    ['5322', 'Header Field Syntax, Folding and Unfolding'],
])]
final class HeaderCodec
{
    /**
     * RFC 5322 unfolding:
     *   obs-fold = CRLF *( WSP )
     * Continuation lines are joined by replacing CRLF + WSP with a single space.
     *
     * @param RawHeaderLine[] $lines
     */
    public function unfold(array $lines): string
    {
        if (\count($lines) === 0) {
            return '';
        }

        // First line, without CRLF
        $buffer = $lines[0]->withoutCrlf();

        // Following lines (continuations)
        $count = \count($lines);
        for ($i = 1; $i < $count; $i++) {
            $line = $lines[$i];

            if ($line->isContinuation()) {
                $buffer .= $this->unfoldedContinuation($line->raw);
            } else {
                // A non-continuation line here is a logic error,
                // but no exception is thrown: the parser handles it
                $buffer .= ' ' . $line->withoutCrlf();
            }
        }

        return $buffer;
    }

    /**
     * What a continuation line adds to its field: CRLF + WSP becomes a space; WSP = space and
     * tab only (a vertical tab stays in the value).
     */
    public function unfoldedContinuation(string $line): string
    {
        return ' ' . ltrim(rtrim($line, Line::CRLF), " \t");
    }

    /**
     * Splits name:value according to RFC 5322.
     *
     * - The first ":" separates the name and the value.
     * - Everything before ":" must be a valid field-name (ASCII, no space).
     * - The value may legitimately contain ":".
     *
     * @return array{name:string, value:string}
     */
    public function splitField(string $unfolded): array
    {
        $pos = strpos($unfolded, ':');

        if ($pos === false) {
            // No ":": invalid line, but it is kept raw
            return [
                'name' => $unfolded,
                'value' => '',
            ];
        }

        $name = substr($unfolded, 0, $pos);
        $value = substr($unfolded, $pos + 1);

        // The WSP (space, tab) following the ":" is not part of the value.
        $value = ltrim($value, " \t");

        return [
            'name' => $name,
            'value' => $value,
        ];
    }

    /**
     * Folds a field over several lines, without a final CRLF (RFC 5322 §2.2.3).
     * Only cuts at a single space, so that unfold() returns exactly the original
     * value. A word longer than the limit stays whole.
     */
    public function fold(string $field, int $maxLength = 76): string
    {
        $words = preg_split('/(?<![ \t]) (?![ \t]|$)/D', $field) ?: [$field];

        // The name and the first word stay together: a lone "Subject:" line is
        // legal but misread by old agents.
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
