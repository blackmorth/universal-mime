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
 * Signs the content of a message as S/MIME. The signature is detached: a reader that
 * ignores S/MIME still displays the message.
 */
#[RFC([
    ['8551', 'S/MIME Version 4.0 Message Specification (section 3.5.3)'],
    ['5652', 'Cryptographic Message Syntax'],
])]
final class SmimeSigner
{
    private readonly \OpenSSLAsymmetricKey $privateKey;

    /**
     * @param string $certificate the sender's certificate, in PEM
     * @param string $privateKey private key, in PEM
     * @param ?string $passphrase password of the private key
     * @param string $intermediates intermediate certificates in PEM, one after the other, to attach
     *                              so that the recipient can trace back to the authority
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
            throw OpensslFailure::because('Unreadable private key');
        }
        // For the others (Ed25519…), OpenSSL would not use the SHA-256 announced below.
        $type = openssl_pkey_get_details($key)['type'] ?? null;
        if (!\in_array($type, [OPENSSL_KEYTYPE_RSA, OPENSSL_KEYTYPE_EC], true)) {
            throw new SecurityException('Unsupported S/MIME key: RSA or elliptic curve expected.');
        }
        if (!@openssl_x509_check_private_key($certificate, $key)) {
            throw OpensslFailure::because('The private key does not match the certificate');
        }
        $this->privateKey = $key;
    }

    /**
     * The message headers (Subject, From…) are not covered by the signature.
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
            $intermediates?->path,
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
            Body::fromString($output->contents()),
        ), 'sha-256');
    }
}
