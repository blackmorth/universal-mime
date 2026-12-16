<?php

declare(strict_types=1);

namespace UniversalMime\Security\AuthenticationResults;

use UniversalMime\Attributes\RFC;

/**
 * Le résultat d'une méthode (dkim, spf, dmarc…) : un "resinfo" du header Authentication-Results.
 */
#[RFC([['8601', 'Message Header Field for Indicating Message Authentication Status (section 2.2)']])]
final class AuthenticationResult
{
    /**
     * @param string $method mot-clé enregistré à l'IANA : "dkim", "spf", "dmarc"…
     * @param string $result mot-clé du résultat : "pass", "fail", "none"… (§2.7)
     * @param array<string, string> $properties "ptype.property" => valeur, ex. ["header.d" => "example.com"]
     */
    public function __construct(
        public readonly string $method,
        public readonly string $result,
        public readonly string $reason = '',
        public readonly array $properties = [],
    ) {
    }
}
