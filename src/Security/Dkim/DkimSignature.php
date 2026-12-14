<?php

declare(strict_types=1);

namespace UniversalMime\Security\Dkim;

use UniversalMime\Attributes\RFC;

/**
 * Header DKIM-Signature reçu, dont la forme est déjà validée.
 *
 * @internal
 */
#[RFC([
    ['6376', 'DKIM Signatures (The DKIM-Signature Header Field, section 3.5, and Validation, section 6.1.1)'],
    ['8301', 'Cryptographic Algorithm and Key Usage Update to DKIM'],
])]
final class DkimSignature
{
    private const DOMAIN = '/^[A-Za-z0-9_](?:[A-Za-z0-9_.-]{0,251}[A-Za-z0-9_])?$/D';

    /**
     * @param string $keyType "rsa" ou "ed25519"
     * @param list<string> $signedHeaders
     * @param string $identityDomain domaine de i=, égal à $domain ou l'un de ses sous-domaines
     * @param ?int $bodyLength octets du corps couverts ; null pour tout le corps
     */
    private function __construct(
        private readonly string $field,
        public readonly string $keyType,
        public readonly string $domain,
        public readonly string $selector,
        public readonly string $identityDomain,
        public readonly Canonicalization $headerForm,
        public readonly Canonicalization $bodyForm,
        public readonly array $signedHeaders,
        public readonly string $bodyHash,
        public readonly string $signature,
        public readonly ?int $bodyLength,
        public readonly ?int $expiration,
    ) {
    }

    /**
     * @throws DkimRejection
     */
    public static function parse(string $field, TagList $tags): self
    {
        $value = static fn (string $name): string => $tags->compact($name)
            ?? throw new DkimRejection(DkimStatus::PermanentError, "Étiquette {$name}= absente.");

        if ($value('v') !== '1') {
            throw new DkimRejection(DkimStatus::PermanentError, 'Version DKIM inconnue.');
        }

        $keyType = match (strtolower($value('a'))) {
            'rsa-sha256' => 'rsa',
            'ed25519-sha256' => 'ed25519',
            // RFC 8301 §3.1 : SHA-1 ne doit plus être accepté.
            'rsa-sha1' => throw new DkimRejection(DkimStatus::Policy, 'Signature en SHA-1.'),
            default => throw new DkimRejection(DkimStatus::PermanentError, 'Algorithme inconnu.'),
        };

        $domain = strtolower($value('d'));
        $selector = $value('s');
        foreach ([$domain, $selector] as $name) {
            if (!preg_match(self::DOMAIN, $name)) {
                throw new DkimRejection(DkimStatus::PermanentError, 'Domaine ou sélecteur invalide.');
            }
        }

        $identity = strtolower($tags->compact('i') ?? "@{$domain}");
        $identityDomain = substr($identity, (int) strrpos($identity, '@') + 1);
        if (!str_contains($identity, '@') || !str_ends_with(".{$identityDomain}", ".{$domain}")) {
            throw new DkimRejection(DkimStatus::PermanentError, 'L\'identité i= est hors du domaine signataire.');
        }

        $signedHeaders = explode(':', strtolower($value('h')));
        if (!\in_array('from', $signedHeaders, true)) {
            throw new DkimRejection(DkimStatus::PermanentError, 'Le From n\'est pas signé.');
        }
        if (!\in_array('dns/txt', $tags->items('q') ?? ['dns/txt'], true)) {
            throw new DkimRejection(DkimStatus::PermanentError, 'Moyen d\'obtenir la clé inconnu.');
        }

        $forms = explode('/', strtolower($tags->compact('c') ?? 'simple/simple'), 2) + [1 => 'simple'];
        $headerForm = Canonicalization::tryFrom($forms[0]);
        $bodyForm = Canonicalization::tryFrom($forms[1]);
        $bodyHash = base64_decode($value('bh'), true);
        $signature = base64_decode($value('b'), true);
        if ($headerForm === null || $bodyForm === null || $bodyHash === false || $signature === false) {
            throw new DkimRejection(DkimStatus::PermanentError, 'Signature mal formée.');
        }

        $signedAt = self::number($tags, 't');
        $expiration = self::number($tags, 'x');
        if ($signedAt !== null && $expiration !== null && $expiration <= $signedAt) {
            throw new DkimRejection(DkimStatus::PermanentError, 'Expiration antérieure à la signature.');
        }

        return new self(
            $field,
            $keyType,
            $domain,
            $selector,
            $identityDomain,
            $headerForm,
            $bodyForm,
            $signedHeaders,
            $bodyHash,
            $signature,
            self::number($tags, 'l'),
            $expiration
        );
    }

    /**
     * Texte couvert par b= : les headers nommés, puis cette signature sans la valeur de b=.
     */
    public function signedText(SignedEmail $email): string
    {
        $text = '';
        $remaining = [];
        foreach ($this->signedHeaders as $name) {
            // §5.4.2 : les occurrences se prennent en partant de la dernière ; un header absent compte pour rien.
            $remaining[$name] ??= $this->othersNamed($name, $email);
            $field = array_pop($remaining[$name]);
            if ($field !== null) {
                $text .= $this->headerForm->header($field) . "\r\n";
            }
        }

        $unsigned = preg_replace('/^([^:]*+:(?:[^;]*+;)*?[ \t\r\n]*+b[ \t\r\n]*+=)[^;]*+/', '$1', $this->field, 1);

        return $text . $this->headerForm->header($unsigned ?? '');
    }

    /**
     * @return list<string>
     */
    private function othersNamed(string $name, SignedEmail $email): array
    {
        return $name === 'dkim-signature'
            ? array_values(array_filter($email->fields($name), fn (string $field): bool => $field !== $this->field))
            : $email->fields($name);
    }

    /**
     * @throws DkimRejection
     */
    private static function number(TagList $tags, string $name): ?int
    {
        $value = $tags->compact($name);
        if ($value === null) {
            return null;
        }

        // 18 chiffres tiennent dans un entier ; la RFC en permet plus, sans usage connu.
        return preg_match('/^\d{1,18}$/D', $value)
            ? (int) $value
            : throw new DkimRejection(DkimStatus::PermanentError, "Nombre invalide dans {$name}=.");
    }
}
