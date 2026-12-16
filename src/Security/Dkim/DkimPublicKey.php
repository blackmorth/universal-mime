<?php

declare(strict_types=1);

namespace UniversalMime\Security\Dkim;

use UniversalMime\Attributes\RFC;

/**
 * Key published in DNS by the signing domain.
 *
 * @internal
 */
#[RFC([
    ['6376', 'DKIM Signatures (Key Textual Representation, section 3.6.1)'],
    ['8301', 'Cryptographic Algorithm and Key Usage Update to DKIM'],
    ['8463', 'Ed25519-SHA256 for DKIM'],
])]
final class DkimPublicKey
{
    /** Read once: reading the key costs more than verifying a signature. */
    private ?\OpenSSLAsymmetricKey $rsa = null;

    private function __construct(
        private readonly string $type,
        private readonly string $bytes,
        public readonly bool $isTest,
        /** The signer cannot act for a subdomain. */
        public readonly bool $isStrict,
    ) {
    }

    /**
     * @throws DkimRejection
     */
    public static function fromRecord(string $record): self
    {
        $tags = TagList::parse($record);
        if ($tags === null || ($tags->get('v') ?? 'DKIM1') !== 'DKIM1' || $tags->get('p') === null) {
            throw new DkimRejection(DkimStatus::PermanentError, 'Malformed published key.');
        }
        if ($tags->compact('p') === '') {
            throw new DkimRejection(DkimStatus::PermanentError, 'Revoked key.');
        }

        $hashes = $tags->items('h') ?? ['sha256'];
        $services = $tags->items('s') ?? ['*'];
        if (!\in_array('sha256', $hashes, true) || array_intersect($services, ['*', 'email']) === []) {
            throw new DkimRejection(DkimStatus::PermanentError, 'Key published for another purpose.');
        }

        $bytes = base64_decode($tags->compact('p') ?? '', true);
        if ($bytes === false) {
            throw new DkimRejection(DkimStatus::PermanentError, 'Malformed published key.');
        }
        $flags = $tags->items('t') ?? [];

        return new self(
            strtolower($tags->compact('k') ?? 'rsa'),
            $bytes,
            \in_array('y', $flags, true),
            \in_array('s', $flags, true)
        );
    }

    /**
     * @param string $type "rsa" or "ed25519"
     * @throws DkimRejection
     */
    public function verifies(string $type, string $text, string $signature): bool
    {
        if ($type !== $this->type) {
            throw new DkimRejection(DkimStatus::PermanentError, 'The published key is not of the announced type.');
        }

        return $type === 'rsa' ? $this->verifiesRsa($text, $signature) : $this->verifiesEd25519($text, $signature);
    }

    private function verifiesRsa(string $text, string $signature): bool
    {
        return openssl_verify($text, $signature, $this->rsa ??= $this->readRsaKey(), OPENSSL_ALGO_SHA256) === 1;
    }

    /** @throws DkimRejection */
    private function readRsaKey(): \OpenSSLAsymmetricKey
    {
        // The RFC describes an RSAPublicKey, but everyone publishes a SubjectPublicKeyInfo.
        $key = $this->rsaKey('PUBLIC KEY') ?? $this->rsaKey('RSA PUBLIC KEY');
        $details = $key === null ? false : openssl_pkey_get_details($key);
        if ($key === null || $details === false || $details['type'] !== OPENSSL_KEYTYPE_RSA) {
            throw new DkimRejection(DkimStatus::PermanentError, 'Unreadable published RSA key.');
        }
        if ($details['bits'] < 1024) {
            throw new DkimRejection(DkimStatus::Policy, 'RSA key under 1024 bits.');
        }

        return $key;
    }

    private function rsaKey(string $label): ?\OpenSSLAsymmetricKey
    {
        $pem = "-----BEGIN {$label}-----\n" . chunk_split(base64_encode($this->bytes), 64, "\n") . "-----END {$label}-----\n";

        return openssl_pkey_get_public($pem) ?: null;
    }

    private function verifiesEd25519(string $text, string $signature): bool
    {
        if (!\extension_loaded('sodium')) {
            throw new DkimRejection(DkimStatus::PermanentError, 'An Ed25519 signature requires the sodium extension.');
        }
        if (\strlen($this->bytes) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
            throw new DkimRejection(DkimStatus::PermanentError, 'Unreadable published Ed25519 key.');
        }

        // RFC 8463 §3: it is the SHA-256 hash of the text that is signed.
        return \strlen($signature) === SODIUM_CRYPTO_SIGN_BYTES
            && sodium_crypto_sign_verify_detached($signature, hash('sha256', $text, true), $this->bytes);
    }
}
