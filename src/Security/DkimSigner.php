<?php

declare(strict_types=1);

namespace UniversalMime\Security;

use UniversalMime\Attributes\RFC;
use UniversalMime\Exception\SecurityException;
use UniversalMime\Exception\WriteException;

/**
 * Signe un email pour le compte d'un domaine. Travaille sur le texte final, car la moindre
 * retouche ensuite invaliderait la signature. Clé RSA ou Ed25519.
 */
#[RFC([
    ['6376', 'DomainKeys Identified Mail (DKIM) Signatures'],
    ['8301', 'Cryptographic Algorithm and Key Usage Update to DKIM'],
    ['8463', 'A New Cryptographic Signature Method for DKIM: Ed25519-SHA256'],
])]
final class DkimSigner
{
    /** RFC 6376 §5.4.1, avec les headers MIME, dont la retouche changerait l'affichage. */
    private const SIGNED_HEADERS = [
        'from', 'sender', 'reply-to', 'subject', 'date', 'message-id', 'to', 'cc',
        'mime-version', 'content-type', 'content-transfer-encoding', 'in-reply-to', 'references',
        'resent-date', 'resent-from', 'resent-to', 'resent-cc',
        'list-id', 'list-help', 'list-unsubscribe', 'list-unsubscribe-post', 'list-subscribe', 'list-post',
        'list-owner', 'list-archive',
    ];

    /**
     * Nommés une fois de plus qu'ils n'apparaissent, pour que personne ne puisse en
     * ajouter un second après signature (RFC 6376 §8.15).
     */
    private const SEALED_HEADERS = ['from', 'reply-to', 'subject', 'date', 'to', 'cc', 'content-type'];

    /** En-tête DER d'une clé privée Ed25519 (RFC 8410 §7) ; les 32 octets de la clé suivent. */
    private const ED25519_PREFIX = "\x30\x2E\x02\x01\x00\x30\x05\x06\x03\x2B\x65\x70\x04\x22\x04\x20";

    private readonly \OpenSSLAsymmetricKey $privateKey;

    /** @var ?non-empty-string clé secrète sodium, si la clé est une Ed25519 */
    private readonly ?string $ed25519Key;

    /**
     * @param string $domain domaine signataire, en ASCII ; pour DMARC, celui du From
     * @param string $selector nom de la clé dans le DNS : <sélecteur>._domainkey.<domaine>
     * @param string $privateKey clé privée, en PEM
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
                throw new SecurityException("Domaine ou sélecteur DKIM invalide : {$name}");
            }
        }

        $key = openssl_pkey_get_private($privateKey, $passphrase);
        if ($key === false) {
            throw OpensslFailure::because('Clé privée illisible');
        }
        $this->privateKey = $key;
        $this->ed25519Key = self::ed25519Key($key);

        if ($this->ed25519Key === null) {
            $details = openssl_pkey_get_details($key);
            // RFC 8301 §3.2 : en dessous, les destinataires rejettent la signature.
            if ($details === false || $details['type'] !== OPENSSL_KEYTYPE_RSA || $details['bits'] < 1024) {
                throw new SecurityException('Clé DKIM refusée : RSA d\'au moins 1024 bits ou Ed25519 attendue.');
            }
        }
    }

    /**
     * Rend l'email précédé de sa signature, à envoyer sans y toucher. Pour signer avec
     * deux clés (RSA et Ed25519), signer le résultat une seconde fois.
     *
     * @param string $email email complet, lignes en CRLF, tel que le rend UniversalMime::write()
     */
    public function sign(string $email, ?\DateTimeInterface $date = null): string
    {
        if (preg_match('/\r(?!\n)|(?<!\r)\n/', $email)) {
            throw new WriteException('DKIM demande des lignes terminées par CRLF.');
        }

        [$headerBlock, $body] = explode("\r\n\r\n", $email, 2) + [1 => ''];
        $headers = $this->relaxedHeaders($headerBlock);
        if (!isset($headers['from'])) {
            throw new WriteException('Un email sans From ne peut pas être signé.');
        }

        $names = [];
        $signedText = '';
        foreach (self::SIGNED_HEADERS as $name) {
            // RFC 6376 §5.4.2 : les occurrences d'un header se signent en partant de la dernière.
            foreach (array_reverse($headers[$name] ?? []) as $field) {
                $names[] = $name;
                $signedText .= $field . "\r\n";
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
            'bh=' . base64_encode(hash('sha256', $this->relaxedBody($body), true)) . ';',
            'b=',
        ]);

        $signature = $this->signature($signedText . $this->relaxedHeader($field));

        return $field . rtrim(chunk_split(base64_encode($signature), 70, "\r\n ")) . "\r\n" . $email;
    }

    private function signature(string $text): string
    {
        if ($this->ed25519Key !== null) {
            // RFC 8463 §3 : c'est l'empreinte SHA-256 du texte qui est signée, pas le texte.
            return sodium_crypto_sign_detached(hash('sha256', $text, true), $this->ed25519Key);
        }
        if (!openssl_sign($text, $signature, $this->privateKey, OPENSSL_ALGO_SHA256) || !\is_string($signature)) {
            throw OpensslFailure::because('Signature DKIM impossible');
        }

        return $signature;
    }

    /**
     * @return array<string, list<string>> headers canoniques, par nom en minuscules
     */
    private function relaxedHeaders(string $headerBlock): array
    {
        $headers = [];
        foreach (preg_split('/\r\n(?![ \t])/', $headerBlock) ?: [] as $field) {
            $headers[strtolower(rtrim(explode(':', $field, 2)[0]))][] = $this->relaxedHeader($field);
        }

        return $headers;
    }

    /**
     * RFC 6376 §3.4.2.
     */
    private function relaxedHeader(string $field): string
    {
        [$name, $value] = explode(':', $field, 2) + [1 => ''];
        $value = preg_replace('/[ \t]+/', ' ', str_replace("\r\n", '', $value)) ?? '';

        return strtolower(rtrim($name)) . ':' . trim($value, ' ');
    }

    /**
     * RFC 6376 §3.4.4.
     */
    private function relaxedBody(string $body): string
    {
        $body = preg_replace(['/(?<![ \t])[ \t]++(?=\r\n|\z)/', '/[ \t]++/'], ['', ' '], $body)
            ?? throw new \RuntimeException('Corps impossible à normaliser.');
        $body = rtrim($body, "\r\n");

        return $body === '' ? '' : $body . "\r\n";
    }

    /**
     * PHP ne signe en Ed25519 par openssl que depuis 8.4 : sodium le fait partout.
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
            throw new SecurityException('Une clé DKIM Ed25519 demande l\'extension sodium.');
        }

        $seed = substr($der, \strlen(self::ED25519_PREFIX), SODIUM_CRYPTO_SIGN_SEEDBYTES);
        if (\strlen($seed) !== SODIUM_CRYPTO_SIGN_SEEDBYTES) {
            throw new SecurityException('Clé Ed25519 tronquée.');
        }

        return sodium_crypto_sign_secretkey(sodium_crypto_sign_seed_keypair($seed));
    }
}
