<?php

declare(strict_types=1);

namespace UniversalMime\Sip;

use UniversalMime\Attributes\RFC;
use UniversalMime\Exception\ParseException;

/**
 * The address of a From, To, Contact, Route or Record-Route header:
 * `"Bob" <sip:bob@biloxi.com;transport=tcp>;tag=a6c85cf`.
 *
 * Without angle brackets, what follows the first ";" are header parameters, not URI parameters
 * (RFC 3261 §20.10): in `sip:bob@biloxi.com;tag=1`, the tag belongs to the header.
 */
#[RFC([
    ['3261', '§20.10 Contact, §20.20 From, §20.39 To, §25.1 name-addr'],
])]
final class SipAddress
{
    public function __construct(
        public readonly string $uri,              // "*" for the Contact of a REGISTER that removes every binding
        public readonly ?string $displayName = null,
        public readonly SipParameters $parameters = new SipParameters(),
    ) {}

    /**
     * @return list<self> every address of the value, in order (Contact, Route and Record-Route list several)
     *
     * @throws ParseException
     */
    public static function listFromValue(string $value): array
    {
        return array_map(self::fromValue(...), ValueSplitter::split($value, ','));
    }

    /**
     * @throws ParseException
     */
    public static function fromValue(string $value): self
    {
        $value = trim($value);
        if ($value === '*') {
            return new self('*');
        }

        $open = self::openingBracket($value);
        if ($open === null) {
            $semicolon = strpos($value, ';');

            return $semicolon === false
                ? new self($value)
                : new self(trim(substr($value, 0, $semicolon)), null, SipParameters::fromString(substr($value, $semicolon + 1), ';'));
        }

        $close = strpos($value, '>', $open);
        if ($close === false) {
            throw new ParseException("Unclosed \"<\" in a SIP address: {$value}");
        }
        $displayName = trim(substr($value, 0, $open));
        if (\strlen($displayName) >= 2 && $displayName[0] === '"' && str_ends_with($displayName, '"')) {
            $displayName = preg_replace('/\\\\(.)/s', '$1', substr($displayName, 1, -1)) ?? '';
        }
        $after = ltrim(substr($value, $close + 1));

        return new self(
            trim(substr($value, $open + 1, $close - $open - 1)),
            $displayName === '' ? null : $displayName,
            SipParameters::fromString(str_starts_with($after, ';') ? substr($after, 1) : $after, ';'),
        );
    }

    /** Identifies the dialog with the Call-ID (RFC 3261 §12). */
    public function tag(): ?string
    {
        return $this->parameters->value('tag');
    }

    public function toHeaderValue(): string
    {
        if ($this->uri === '*') {
            return '*';
        }
        $parameters = $this->parameters->toString(';');
        $displayName = $this->displayName === null ? '' : '"' . addcslashes($this->displayName, '"\\') . '" ';

        // Always in brackets: a URI holding ";", "," or "?" would otherwise change meaning.
        return $displayName . '<' . $this->uri . '>' . ($parameters === '' ? '' : ';' . $parameters);
    }

    /** The "<" of the name-addr, outside the quoted display name. */
    private static function openingBracket(string $value): ?int
    {
        $inQuotes = false;
        $length = \strlen($value);
        for ($i = 0; $i < $length; $i++) {
            if ($inQuotes && $value[$i] === '\\') {
                $i++;
            } elseif ($value[$i] === '"') {
                $inQuotes = !$inQuotes;
            } elseif (!$inQuotes && $value[$i] === '<') {
                return $i;
            }
        }

        return null;
    }
}
