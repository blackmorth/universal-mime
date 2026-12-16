<?php

declare(strict_types=1);

namespace UniversalMime\Security;

use UniversalMime\Model\Entity;
use UniversalMime\Attributes\RFC;
use UniversalMime\Exception\SecurityException;
use UniversalMime\Model\Part;
use UniversalMime\Parser\MimeParser;
use UniversalMime\Parser\Stream\MemoryStream;
use UniversalMime\UniversalMime;

/**
 * Opens S/MIME content with the openssl extension. Content signed then encrypted
 * opens in two calls: decrypt(), then verify() on the result.
 */
#[RFC([
    ['8551', 'S/MIME Version 4.0 Message Specification'],
])]
final class SmimeReader
{
    private const ENVELOPE_TYPES = ['application/pkcs7-mime', 'application/x-pkcs7-mime'];
    private const SIGNATURE_TYPES = ['application/pkcs7-signature', 'application/x-pkcs7-signature'];

    private readonly MimeParser $mimeParser;

    public function __construct(?MimeParser $mimeParser = null)
    {
        if (!\extension_loaded('openssl')) {
            throw new SecurityException('S/MIME demande l\'extension openssl.');
        }
        $this->mimeParser = $mimeParser ?? UniversalMime::defaultParser();
    }

    /**
     * Encryption alone says nothing about the author, and the old CBC mode does not protect
     * against modification: do not load the remote resources of a decrypted HTML.
     *
     * @param string $certificate the recipient's certificate, in PEM
     * @param string $privateKey the recipient's private key, in PEM
     * @param ?string $passphrase password of the private key
     */
    public function decrypt(
        Entity $container,
        string $certificate,
        #[\SensitiveParameter]
        string $privateKey,
        #[\SensitiveParameter]
        ?string $passphrase = null,
    ): OpenedContent {
        $encrypted = new TemporaryFile($this->envelope($container));
        $decrypted = new TemporaryFile();

        $key = openssl_pkey_get_private($privateKey, $passphrase);
        if ($key === false) {
            throw OpensslFailure::because('Unreadable private key');
        }

        if (!@openssl_cms_decrypt($encrypted->path, $decrypted->path, $certificate, $key, OPENSSL_ENCODING_DER)) {
            throw OpensslFailure::because('S/MIME decryption failed');
        }

        return new OpenedContent($this->mimeParser->parseEntity(new MemoryStream($decrypted->contents())));
    }

    /**
     * Verifies a multipart/signed or a signed application/pkcs7-mime.
     *
     * @param string[] $trustedAuthorities files or folders of authority certificates;
     *                                     empty for the system's
     */
    public function verify(Entity $container, array $trustedAuthorities = []): OpenedContent
    {
        $certificates = new TemporaryFile();

        if ($container->contentType()->mime() === 'multipart/signed') {
            $parts = SignedParts::of($container, self::SIGNATURE_TYPES);
            $signed = new TemporaryFile($parts->signedBytes);
            $signature = new TemporaryFile($parts->signature);

            $isValid = @openssl_cms_verify(
                $signed->path,
                OPENSSL_CMS_DETACHED | OPENSSL_CMS_BINARY,
                $certificates->path,
                $trustedAuthorities,
                sigfile: $signature->path,
                encoding: OPENSSL_ENCODING_DER,
            );
            $readContent = static fn (): Part => $parts->content;
        } else {
            $envelope = new TemporaryFile($this->envelope($container));
            $signed = new TemporaryFile();

            $isValid = @openssl_cms_verify(
                $envelope->path,
                OPENSSL_CMS_BINARY,
                $certificates->path,
                $trustedAuthorities,
                content: $signed->path,
                encoding: OPENSSL_ENCODING_DER,
            );
            $readContent = fn (): Part => $this->mimeParser->parseEntity(new MemoryStream($signed->contents()));
        }

        if (!$isValid) {
            throw OpensslFailure::because('S/MIME signature rejected');
        }

        preg_match_all('/-----BEGIN CERTIFICATE-----.+?-----END CERTIFICATE-----/s', $certificates->contents(), $signers);

        return new OpenedContent($readContent(), $signers[0]);
    }

    private function envelope(Entity $container): string
    {
        $contents = $container->body()?->contents() ?? '';
        if ($contents === '' || !\in_array($container->contentType()->mime(), self::ENVELOPE_TYPES, true)) {
            throw new SecurityException('The content is not an application/pkcs7-mime.');
        }

        return $contents;
    }
}
