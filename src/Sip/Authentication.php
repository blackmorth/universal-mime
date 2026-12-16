<?php

declare(strict_types=1);

namespace UniversalMime\Sip;

use UniversalMime\Attributes\RFC;
use UniversalMime\Exception\ParseException;

/**
 * A challenge (WWW-Authenticate, Proxy-Authenticate) or credentials (Authorization,
 * Proxy-Authorization): `Digest realm="atlanta.com", nonce="84a4cc6f", qop="auth"`. Same syntax in
 * HTTP, so this reads both.
 */
#[RFC([
    ['3261', '§22 Usage of HTTP Authentication, §25.1 challenge and credentials'],
    ['9110', '§11 HTTP Authentication'],
])]
final class Authentication
{
    public function __construct(
        public readonly string $scheme,                                  // "Digest", "Bearer"…
        public readonly SipParameters $parameters = new SipParameters(),
        public readonly ?string $token68 = null,                         // "Bearer mF_9.B5f-4.1JqM"
    ) {}

    /**
     * @throws ParseException
     */
    public static function fromValue(string $value): self
    {
        if (preg_match('/^\s*([A-Za-z0-9!#$%&\'*+.^_`|~-]+)(?:\s+(.*))?$/Ds', $value, $match) !== 1) {
            throw new ParseException("Invalid authentication value: {$value}");
        }
        $rest = trim($match[2] ?? '');
        if (preg_match('/^[A-Za-z0-9\-._~+\/]+=*$/D', $rest) === 1) {
            return new self($match[1], new SipParameters(), $rest);
        }

        return new self($match[1], SipParameters::fromString($rest, ','));
    }

    public function parameter(string $name): ?string
    {
        return $this->parameters->value($name);
    }

    public function toHeaderValue(): string
    {
        $rest = $this->token68 ?? $this->parameters->toString(', ');

        return $rest === '' ? $this->scheme : $this->scheme . ' ' . $rest;
    }
}
