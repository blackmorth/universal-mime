<?php

declare(strict_types=1);

namespace UniversalMime\Security\Dkim;

/**
 * Result of one of the DKIM signatures of an email.
 */
final class DkimResult
{
    /**
     * @param string $domain domain that signed. Anyone can sign for their own domain:
     *                       compare it with the From's before granting trust.
     * @param string[] $signedHeaders lowercase names of the covered headers; the others may have been modified
     * @param bool $isTest the domain says it is testing: a failure must not penalise the email
     */
    public function __construct(
        public readonly DkimStatus $status,
        public readonly string $domain,
        public readonly string $selector,
        public readonly string $reason = '',
        public readonly array $signedHeaders = [],
        public readonly bool $isTest = false,
    ) {
    }

    public function isValid(): bool
    {
        return $this->status === DkimStatus::Pass;
    }
}
