<?php

declare(strict_types=1);

namespace UniversalMime\Security;

use UniversalMime\Attributes\RFC;
use UniversalMime\Exception\SecurityException;
use UniversalMime\Security\Dkim\DkimPublicKey;
use UniversalMime\Security\Dkim\DkimRejection;
use UniversalMime\Security\Dkim\DkimResult;
use UniversalMime\Security\Dkim\DkimSignature;
use UniversalMime\Security\Dkim\DkimStatus;
use UniversalMime\Security\Dkim\SignedEmail;
use UniversalMime\Security\Dkim\SystemTxtRecordResolver;
use UniversalMime\Security\Dkim\TagList;
use UniversalMime\Security\Dkim\TxtRecordResolver;

/**
 * Verifies the DKIM signatures of a received email. The public key is read from DNS.
 */
#[RFC([
    ['6376', 'DomainKeys Identified Mail (DKIM) Signatures (Verifier Actions, section 6)'],
    ['8301', 'Cryptographic Algorithm and Key Usage Update to DKIM'],
    ['8463', 'A New Cryptographic Signature Method for DKIM: Ed25519-SHA256'],
])]
final class DkimVerifier
{
    /** Beyond this, an email would mostly serve to keep the verifier and DNS busy. */
    private const MAX_SIGNATURES = 10;

    /** Kept keys: a batch of emails comes from a few domains, but memory stays bounded. */
    private const MAX_CACHED_KEYS = 100;

    /** @var array<string, DkimPublicKey> by TXT record: a changed key is read again */
    private array $keys = [];

    /** A second, unsigned copy might be the one the reader displays. */
    private const UNIQUE_HEADERS = ['from', 'sender', 'reply-to', 'to', 'cc', 'subject', 'date', 'message-id', 'content-type'];

    public function __construct(private readonly TxtRecordResolver $resolver = new SystemTxtRecordResolver())
    {
        if (!\extension_loaded('openssl')) {
            throw new SecurityException('DKIM demande l\'extension openssl.');
        }
    }

    /**
     * @param string $email email as received, octet for octet: read then rewritten, it would no
     *                      longer be identical
     * @param ?\DateTimeInterface $now reception date, to judge expiry
     * @return list<DkimResult> one per signature; empty if the email is not signed
     */
    public function verify(string $email, ?\DateTimeInterface $now = null): array
    {
        // Unix servers often store emails with bare LF, although they travelled with CRLF.
        if (!str_contains($email, "\r\n")) {
            $email = str_replace("\n", "\r\n", $email);
        }

        // mbox envelope line (RFC 4155), added when stored: it is not a header.
        $email = preg_replace('/\AFrom [^\r\n]*+\r\n/', '', $email) ?? $email;

        $signedEmail = new SignedEmail($email);
        $time = ($now ?? new \DateTimeImmutable())->getTimestamp();

        return array_map(
            fn(string $field): DkimResult => $this->verifyField($field, $signedEmail, $time),
            \array_slice($signedEmail->fields('dkim-signature'), 0, self::MAX_SIGNATURES),
        );
    }

    private function verifyField(string $field, SignedEmail $email, int $time): DkimResult
    {
        $tags = TagList::parse(explode(':', $field, 2)[1] ?? '');
        $domain = strtolower($tags?->compact('d') ?? '');
        $selector = $tags?->compact('s') ?? '';
        if ($tags === null) {
            return new DkimResult(DkimStatus::PermanentError, $domain, $selector, 'Malformed signature.');
        }

        $key = null;
        try {
            if (!$email->hasValidHeaders) {
                throw new DkimRejection(DkimStatus::PermanentError, 'The email headers are malformed.');
            }
            $signature = DkimSignature::parse($field, $tags);
            if ($signature->expiration !== null && $signature->expiration < $time) {
                throw new DkimRejection(DkimStatus::PermanentError, 'Expired signature.');
            }
            // Before querying DNS: a modified body is enough to conclude.
            $this->checkBody($signature, $email);
            $key = $this->publicKey($signature);
            $this->checkSignature($signature, $key, $email);
            $this->checkCoverage($signature, $email);
        } catch (DkimRejection $rejection) {
            return new DkimResult($rejection->status, $domain, $selector, $rejection->getMessage(), isTest: $key !== null && $key->isTest);
        }

        return new DkimResult(
            DkimStatus::Pass,
            $domain,
            $selector,
            signedHeaders: array_values(array_unique($signature->signedHeaders)),
            isTest: $key->isTest,
        );
    }

    /**
     * @throws DkimRejection
     */
    private function checkBody(DkimSignature $signature, SignedEmail $email): void
    {
        $body = $signature->bodyForm->body($email->body);
        if ($signature->bodyLength !== null) {
            if ($signature->bodyLength > \strlen($body)) {
                throw new DkimRejection(DkimStatus::Fail, 'The body is shorter than the signed part.');
            }
            $body = substr($body, 0, $signature->bodyLength);
        }

        if (!hash_equals($signature->bodyHash, hash('sha256', $body, true))) {
            throw new DkimRejection(DkimStatus::Fail, 'The body was modified.');
        }
    }

    /**
     * @throws DkimRejection
     */
    private function publicKey(DkimSignature $signature): DkimPublicKey
    {
        $records = $this->resolver->txtRecords("{$signature->selector}._domainkey.{$signature->domain}");
        if ($records === null) {
            throw new DkimRejection(DkimStatus::TemporaryError, 'DNS does not answer.');
        }
        if ($records === []) {
            throw new DkimRejection(DkimStatus::PermanentError, 'No published key.');
        }

        $key = $this->keys[$records[0]] ??= DkimPublicKey::fromRecord($records[0]);
        if (\count($this->keys) > self::MAX_CACHED_KEYS) {
            array_shift($this->keys);
        }
        if ($key->isStrict && $signature->identityDomain !== $signature->domain) {
            throw new DkimRejection(DkimStatus::PermanentError, 'The key is not valid for subdomains.');
        }

        return $key;
    }

    /**
     * @throws DkimRejection
     */
    private function checkSignature(DkimSignature $signature, DkimPublicKey $key, SignedEmail $email): void
    {
        if (!$key->verifies($signature->keyType, $signature->signedText($email), $signature->signature)) {
            throw new DkimRejection(DkimStatus::Fail, 'The headers were modified, or the signature is wrong.');
        }
    }

    /**
     * RFC 6376 §8.2 and §8.15: a correct signature may leave room for added content.
     *
     * @throws DkimRejection
     */
    private function checkCoverage(DkimSignature $signature, SignedEmail $email): void
    {
        if ($signature->bodyLength !== null && $signature->bodyLength < \strlen($signature->bodyForm->body($email->body))) {
            throw new DkimRejection(DkimStatus::Policy, 'The end of the body is not signed.');
        }

        $signedCounts = array_count_values($signature->signedHeaders);
        foreach (self::UNIQUE_HEADERS as $name) {
            $count = \count($email->fields($name));
            if ($count > 1 && $count > ($signedCounts[$name] ?? 0)) {
                throw new DkimRejection(DkimStatus::Policy, "Several {$name} headers, one of them unsigned.");
            }
        }
    }
}
