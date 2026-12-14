<?php

declare(strict_types=1);

namespace UniversalMime\Security;

use UniversalMime\Attributes\RFC;
use UniversalMime\Exception\SecurityException;
use UniversalMime\Model\Body;
use UniversalMime\Model\Header;
use UniversalMime\Model\HeaderBag;
use UniversalMime\Model\Message;
use UniversalMime\Model\Part;

/**
 * Signe le contenu d'un message en S/MIME. La signature est détachée : un lecteur qui
 * ignore S/MIME affiche quand même le message.
 */
#[RFC([
    ['8551', 'S/MIME Version 4.0 Message Specification (section 3.5.3)'],
    ['5652', 'Cryptographic Message Syntax'],
])]
final class SmimeSigner
{
    private readonly \OpenSSLAsymmetricKey $privateKey;

    /**
     * @param string $certificate certificat de l'expéditeur, en PEM
     * @param string $privateKey clé privée, en PEM
     * @param ?string $passphrase mot de passe de la clé privée
     * @param string $intermediates certificats intermédiaires en PEM, l'un après l'autre, à joindre
     *                              pour que le destinataire puisse remonter jusqu'à l'autorité
     */
    public function __construct(
        private readonly string $certificate,
        #[\SensitiveParameter]
        string $privateKey,
        #[\SensitiveParameter]
        ?string $passphrase = null,
        private readonly string $intermediates = '',
    ) {
        if (!\extension_loaded('openssl')) {
            throw new SecurityException('S/MIME demande l\'extension openssl.');
        }

        $key = openssl_pkey_get_private($privateKey, $passphrase);
        if ($key === false) {
            throw OpensslFailure::because('Clé privée illisible');
        }
        // Pour les autres (Ed25519…), OpenSSL n'emploierait pas le SHA-256 annoncé plus bas.
        $type = openssl_pkey_get_details($key)['type'] ?? null;
        if (!\in_array($type, [OPENSSL_KEYTYPE_RSA, OPENSSL_KEYTYPE_EC], true)) {
            throw new SecurityException('Clé S/MIME non prise en charge : RSA ou courbe elliptique attendue.');
        }
        if (!@openssl_x509_check_private_key($certificate, $key)) {
            throw OpensslFailure::because('La clé privée ne correspond pas au certificat');
        }
        $this->privateKey = $key;
    }

    /**
     * Les headers du message (Subject, From…) ne sont pas couverts par la signature.
     */
    public function sign(Message $message): Message
    {
        $content = new SignableContent($message);
        $input = new TemporaryFile($content->bytes);
        $output = new TemporaryFile();
        $intermediates = $this->intermediates === '' ? null : new TemporaryFile($this->intermediates);

        $isSigned = @openssl_cms_sign(
            $input->path,
            $output->path,
            $this->certificate,
            $this->privateKey,
            [],
            OPENSSL_CMS_DETACHED | OPENSSL_CMS_BINARY,
            OPENSSL_ENCODING_DER,
            $intermediates?->path
        );
        if (!$isSigned) {
            throw OpensslFailure::because('Signature S/MIME impossible');
        }

        return $content->signedBy(new Part(
            new HeaderBag([
                new Header('Content-Type', 'application/pkcs7-signature; name=smime.p7s'),
                new Header('Content-Disposition', 'attachment; filename=smime.p7s'),
                new Header('Content-Transfer-Encoding', 'base64'),
            ]),
            Body::fromString($output->contents())
        ), 'sha-256');
    }
}
