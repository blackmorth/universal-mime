<?php

declare(strict_types=1);

namespace UniversalMime\Security\AuthenticationResults;

use UniversalMime\Attributes\RFC;

/**
 * The result of one method (dkim, spf, dmarc…): a "resinfo" of the Authentication-Results header.
 */
#[RFC([['8601', 'Message Header Field for Indicating Message Authentication Status (section 2.2)']])]
final class AuthenticationResult
{
    /**
     * @param string $method IANA-registered keyword: "dkim", "spf", "dmarc"…
     * @param string $result result keyword: "pass", "fail", "none"… (§2.7)
     * @param array<string, string> $properties "ptype.property" => value, e.g. ["header.d" => "example.com"]
     */
    public function __construct(
        public readonly string $method,
        public readonly string $result,
        public readonly string $reason = '',
        public readonly array $properties = [],
    ) {
    }
}
