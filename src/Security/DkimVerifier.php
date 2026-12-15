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
 * Vérifie les signatures DKIM d'un email reçu. La clé publique est lue dans le DNS.
 */
#[RFC([
    ['6376', 'DomainKeys Identified Mail (DKIM) Signatures (Verifier Actions, section 6)'],
    ['8301', 'Cryptographic Algorithm and Key Usage Update to DKIM'],
    ['8463', 'A New Cryptographic Signature Method for DKIM: Ed25519-SHA256'],
])]
final class DkimVerifier
{
    /** Au-delà, un email servirait surtout à faire travailler le vérificateur et le DNS. */
    private const MAX_SIGNATURES = 10;

    /** Clés gardées : un lot d'emails vient de quelques domaines, mais la mémoire reste bornée. */
    private const MAX_CACHED_KEYS = 100;

    /** @var array<string, DkimPublicKey> par enregistrement TXT : une clé changée est relue */
    private array $keys = [];

    /** Un second exemplaire, non signé, serait peut-être celui que le lecteur affiche. */
    private const UNIQUE_HEADERS = ['from', 'sender', 'reply-to', 'to', 'cc', 'subject', 'date', 'message-id', 'content-type'];

    public function __construct(private readonly TxtRecordResolver $resolver = new SystemTxtRecordResolver())
    {
        if (!\extension_loaded('openssl')) {
            throw new SecurityException('DKIM demande l\'extension openssl.');
        }
    }

    /**
     * @param string $email email tel que reçu, octet pour octet : lu puis réécrit, il ne serait
     *                      plus identique
     * @param ?\DateTimeInterface $now date de réception, pour juger de l'expiration
     * @return list<DkimResult> un par signature ; vide si l'email n'est pas signé
     */
    public function verify(string $email, ?\DateTimeInterface $now = null): array
    {
        // Les serveurs Unix rangent souvent les emails en LF seul, alors qu'ils ont circulé en CRLF.
        if (!str_contains($email, "\r\n")) {
            $email = str_replace("\n", "\r\n", $email);
        }

        // Ligne d'enveloppe du format mbox (RFC 4155), ajoutée au rangement : elle n'est pas un header.
        $email = preg_replace('/\AFrom [^\r\n]*+\r\n/', '', $email) ?? $email;

        $signedEmail = new SignedEmail($email);
        $time = ($now ?? new \DateTimeImmutable())->getTimestamp();

        return array_map(
            fn (string $field): DkimResult => $this->verifyField($field, $signedEmail, $time),
            \array_slice($signedEmail->fields('dkim-signature'), 0, self::MAX_SIGNATURES)
        );
    }

    private function verifyField(string $field, SignedEmail $email, int $time): DkimResult
    {
        $tags = TagList::parse(explode(':', $field, 2)[1] ?? '');
        $domain = strtolower($tags?->compact('d') ?? '');
        $selector = $tags?->compact('s') ?? '';
        if ($tags === null) {
            return new DkimResult(DkimStatus::PermanentError, $domain, $selector, 'Signature mal formée.');
        }

        $key = null;
        try {
            if (!$email->hasValidHeaders) {
                throw new DkimRejection(DkimStatus::PermanentError, 'Les headers de l\'email sont mal formés.');
            }
            $signature = DkimSignature::parse($field, $tags);
            if ($signature->expiration !== null && $signature->expiration < $time) {
                throw new DkimRejection(DkimStatus::PermanentError, 'Signature expirée.');
            }
            // Avant d'interroger le DNS : un corps modifié suffit à conclure.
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
            isTest: $key->isTest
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
                throw new DkimRejection(DkimStatus::Fail, 'Le corps est plus court que la partie signée.');
            }
            $body = substr($body, 0, $signature->bodyLength);
        }

        if (!hash_equals($signature->bodyHash, hash('sha256', $body, true))) {
            throw new DkimRejection(DkimStatus::Fail, 'Le corps a été modifié.');
        }
    }

    /**
     * @throws DkimRejection
     */
    private function publicKey(DkimSignature $signature): DkimPublicKey
    {
        $records = $this->resolver->txtRecords("{$signature->selector}._domainkey.{$signature->domain}");
        if ($records === null) {
            throw new DkimRejection(DkimStatus::TemporaryError, 'Le DNS ne répond pas.');
        }
        if ($records === []) {
            throw new DkimRejection(DkimStatus::PermanentError, 'Aucune clé publiée.');
        }

        $key = $this->keys[$records[0]] ??= DkimPublicKey::fromRecord($records[0]);
        if (\count($this->keys) > self::MAX_CACHED_KEYS) {
            array_shift($this->keys);
        }
        if ($key->isStrict && $signature->identityDomain !== $signature->domain) {
            throw new DkimRejection(DkimStatus::PermanentError, 'La clé ne vaut pas pour les sous-domaines.');
        }

        return $key;
    }

    /**
     * @throws DkimRejection
     */
    private function checkSignature(DkimSignature $signature, DkimPublicKey $key, SignedEmail $email): void
    {
        if (!$key->verifies($signature->keyType, $signature->signedText($email), $signature->signature)) {
            throw new DkimRejection(DkimStatus::Fail, 'Les headers ont été modifiés, ou la signature est fausse.');
        }
    }

    /**
     * RFC 6376 §8.2 et §8.15 : une signature juste peut laisser place à du contenu ajouté.
     *
     * @throws DkimRejection
     */
    private function checkCoverage(DkimSignature $signature, SignedEmail $email): void
    {
        if ($signature->bodyLength !== null && $signature->bodyLength < \strlen($signature->bodyForm->body($email->body))) {
            throw new DkimRejection(DkimStatus::Policy, 'La fin du corps n\'est pas signée.');
        }

        $signedCounts = array_count_values($signature->signedHeaders);
        foreach (self::UNIQUE_HEADERS as $name) {
            $count = \count($email->fields($name));
            if ($count > 1 && $count > ($signedCounts[$name] ?? 0)) {
                throw new DkimRejection(DkimStatus::Policy, "Plusieurs headers {$name}, dont un non signé.");
            }
        }
    }
}
