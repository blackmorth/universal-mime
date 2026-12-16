<?php

declare(strict_types=1);

namespace UniversalMime\Security\Dkim;

use UniversalMime\Attributes\RFC;

/**
 * Puts the text in its signed form. "simple" tolerates almost no change on the
 * way, "relaxed" ignores spaces and folding.
 *
 * @internal
 */
#[RFC([
    ['6376', 'DKIM Signatures (Canonicalization, section 3.4)'],
])]
enum Canonicalization: string
{
    case Simple = 'simple';
    case Relaxed = 'relaxed';

    /**
     * @param string $field complete header, without its final CRLF
     */
    public function header(string $field): string
    {
        if ($this === self::Simple) {
            return $field;
        }

        [$name, $value] = explode(':', $field, 2) + [1 => ''];
        $value = preg_replace('/[ \t]+/', ' ', str_replace("\r\n", '', $value)) ?? '';

        return strtolower(rtrim($name)) . ':' . trim($value, ' ');
    }

    public function body(string $body): string
    {
        if ($this === self::Relaxed) {
            $body = preg_replace(['/(?<![ \t])[ \t]++(?=\r\n|\z)/', '/[ \t]++/'], ['', ' '], $body)
                ?? throw new \RuntimeException('Cannot canonicalise the body.');
        }

        // Trailing empty lines do not count.
        $end = \strlen($body);
        while ($end >= 2 && $body[$end - 1] === "\n" && $body[$end - 2] === "\r") {
            $end -= 2;
        }
        $body = substr($body, 0, $end);

        // §3.4.3 and §3.4.4: an empty body is a CRLF in "simple", and nothing in "relaxed".
        return $body === '' && $this === self::Relaxed ? '' : $body . "\r\n";
    }
}
