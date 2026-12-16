<?php

declare(strict_types=1);

namespace UniversalMime\Security;

use UniversalMime\Attributes\RFC;
use UniversalMime\Exception\SecurityException;
use UniversalMime\Exception\WriteException;
use UniversalMime\Security\Dkim\Canonicalization;
use UniversalMime\Security\Dkim\SignedEmail;

/**
 * Signs an email on behalf of a domain. Works on the final text, since the slightest
 * later change would invalidate the signature. RSA or Ed25519 key.
 */
#[RFC([
    ['6376', 'DomainKeys Identified Mail (DKIM) Signatures'],
    ['8301', 'Cryptographic Algorithm and Key Usage Update to DKIM'],
    ['8463', 'A New Cryptographic Signature Method for DKIM: Ed25519-SHA256'],
])]
final class DkimSigner
{
    /** RFC 6376 §5.4.1, plus the MIME headers, whose alteration would change the display. */
    private const SIGNED_HEADERS = [
        'from', 'sender', 'reply-to', 'subject', 'date', 'message-id', 'to', 'cc',
        'mime-version', 'content-type', 'content-transfer-encoding', 'in-reply-to', 'references',
        'resent-date', 'resent-from', 'resent-to', 'resent-cc',
        'list-id', 'list-help', 'list-unsubscribe', 'list-unsubscribe-post', 'list-subscribe', 'list-post',
        'list-owner', 'list-archive',
    ];

    /**
     * Named once more than they appear, so that nobody can add
     * a second one after signing (RFC 6376 §8.15).
     */
    private const SEALED_HEADERS = ['from', 'reply-to', 'subject', 'date', 'to', 'cc', 'content-type'];

    /** DER header of an Ed25519 private key (RFC 8410 §7); the 32 key octets follow. */
    private const ED25519_PREFIX = "\x30\x2E\x02\x01\x00\x30\x05\x06\x03\x2B\x65\x70\x04\x22\x04\x20";

    private readonly \OpenSSLAsymmetricKey $privateKey;

    /** @var ?non-empty-string sodium secret key, if the key is Ed25519 */
    private readonly ?string $ed25519Key;

    /**
     * @param string $domain signing domain, in ASCII; for DMARC, the From's
     * @param string $selector name of the key in DNS: <selector>._domainkey.<domain>
     * @param string $privateKey private key, in PEM
     */
    public function __construct(
        private readonly string $domain,
        private readonly string $selector,
        #[\SensitiveParameter]
        string $privateKey,
        #[\SensitiveParameter]
        ?string $passphrase = null,
    ) {
        if (!\extension_loaded('openssl')) {
            throw new SecurityException('DKIM demande l\'extension openssl.');
        }
        foreach ([$domain, $selector] as $name) {
            if (!preg_match('/^[A-Za-z0-9_](?:[A-Za-z0-9._-]*[A-Za-z0-9])?$/D', $name)) {
                throw new SecurityException("Invalid DKIM domain or selector: {$name}");
            }
        }

        $key = openssl_pkey_get_private($privateKey, $passphrase);
        if ($key === false) {
            throw OpensslFailure::because('Unreadable private key');
        }
        $this->privateKey = $key;
        $this->ed25519Key = self::ed25519Key($key);

        if ($this->ed25519Key === null) {
            $details = openssl_pkey_get_details($key);
            // RFC 8301 §3.2: below this, recipients reject the signature.
            if ($details === false || $details['type'] !== OPENSSL_KEYTYPE_RSA || $details['bits'] < 1024) {
                throw new SecurityException('DKIM key rejected: RSA of at least 1024 bits or Ed25519 expected.');
            }
        }
    }

    /**
     * Returns the email preceded by its signature, to send untouched. To sign with
     * two keys (RSA and Ed25519), sign the result a second time.
     *
     * @param string $email complete email, CRLF lines, as returned by UniversalMime::write()
     */
    public function sign(string $email, ?\DateTimeInterface $date = null): string
    {
        if (preg_match('/\r(?!\n)|(?<!\r)\n/', $email)) {
            throw new WriteException('DKIM requires lines ending with CRLF.');
        }

        $form = Canonicalization::Relaxed;
        $unsigned = new SignedEmail($email);
        if ($unsigned->fields('from') === []) {
            throw new WriteException('An email without From cannot be signed.');
        }

        $names = [];
        $signedText = '';
        foreach (self::SIGNED_HEADERS as $name) {
            // RFC 6376 §5.4.2: occurrences of a header are signed starting from the last one.
            foreach (array_reverse($unsigned->fields($name)) as $field) {
                $names[] = $name;
                $signedText .= $form->header($field) . "\r\n";
            }
            if (\in_array($name, self::SEALED_HEADERS, true)) {
                $names[] = $name;
            }
        }

        $field = implode("\r\n ", [
            'DKIM-Signature: v=1; a=' . ($this->ed25519Key === null ? 'rsa-sha256' : 'ed25519-sha256') . '; c=relaxed/relaxed;',
            "d={$this->domain}; s={$this->selector};",
            't=' . ($date ?? new \DateTimeImmutable())->getTimestamp() . ';',
            'h=' . wordwrap(implode(' : ', $names), 70, "\r\n ") . ';',
            'bh=' . base64_encode(hash('sha256', $form->body($unsigned->body), true)) . ';',
            'b=',
        ]);

        $signature = $this->signature($signedText . $form->header($field));

        return $field . rtrim(chunk_split(base64_encode($signature), 70, "\r\n ")) . "\r\n" . $email;
    }

    private function signature(string $text): string
    {
        if ($this->ed25519Key !== null) {
            // RFC 8463 §3: it is the SHA-256 hash of the text that is signed, not the text.
            return sodium_crypto_sign_detached(hash('sha256', $text, true), $this->ed25519Key);
        }
        if (!openssl_sign($text, $signature, $this->privateKey, OPENSSL_ALGO_SHA256) || !\is_string($signature)) {
            throw OpensslFailure::because('Signature DKIM impossible');
        }

        return $signature;
    }

    /**
     * PHP only signs Ed25519 through openssl since 8.4: sodium does it everywhere.
     *
     * @return ?non-empty-string
     */
    private static function ed25519Key(\OpenSSLAsymmetricKey $key): ?string
    {
        if (!openssl_pkey_export($key, $pem) || !\is_string($pem)) {
            return null;
        }
        $der = (string) base64_decode(preg_replace('/-----[^-]+-----|\s/', '', $pem) ?? '', true);
        if (!str_starts_with($der, self::ED25519_PREFIX)) {
            return null;
        }
        if (!\extension_loaded('sodium')) {
            throw new SecurityException('An Ed25519 DKIM key requires the sodium extension.');
        }

        $seed = substr($der, \strlen(self::ED25519_PREFIX), SODIUM_CRYPTO_SIGN_SEEDBYTES);
        if (\strlen($seed) !== SODIUM_CRYPTO_SIGN_SEEDBYTES) {
            throw new SecurityException('Truncated Ed25519 key.');
        }

        return sodium_crypto_sign_secretkey(sodium_crypto_sign_seed_keypair($seed));
    }
}
