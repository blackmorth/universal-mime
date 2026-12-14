<?php

declare(strict_types=1);

namespace UniversalMime\Security;

use UniversalMime\Attributes\RFC;
use UniversalMime\Exception\SecurityException;
use UniversalMime\Model\Message;
use UniversalMime\Model\Part;
use UniversalMime\Parser\MimeParser;
use UniversalMime\Parser\Stream\MemoryStream;
use UniversalMime\UniversalMime;

/**
 * Ouvre les contenus S/MIME avec l'extension openssl. Un contenu signé puis chiffré
 * s'ouvre en deux appels : decrypt(), puis verify() sur le résultat.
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
     * Le chiffrement seul ne dit rien de l'auteur, et l'ancien mode CBC ne protège pas
     * contre une modification : ne pas charger les ressources distantes d'un HTML déchiffré.
     *
     * @param string $certificate certificat du destinataire, en PEM
     * @param string $privateKey clé privée du destinataire, en PEM
     * @param ?string $passphrase mot de passe de la clé privée
     */
    public function decrypt(
        Part|Message $container,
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
            throw $this->failure('Clé privée illisible');
        }

        if (!@openssl_cms_decrypt($encrypted->path, $decrypted->path, $certificate, $key, OPENSSL_ENCODING_DER)) {
            throw $this->failure('Déchiffrement S/MIME impossible');
        }

        return new OpenedContent($this->mimeParser->parseEntity(new MemoryStream($decrypted->contents())));
    }

    /**
     * Vérifie un multipart/signed ou un application/pkcs7-mime signé.
     *
     * @param string[] $trustedAuthorities fichiers ou dossiers de certificats d'autorités ;
     *                                     vide pour celles du système
     */
    public function verify(Part|Message $container, array $trustedAuthorities = []): OpenedContent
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
            throw $this->failure('Signature S/MIME refusée');
        }

        preg_match_all('/-----BEGIN CERTIFICATE-----.+?-----END CERTIFICATE-----/s', $certificates->contents(), $signers);

        return new OpenedContent($readContent(), $signers[0]);
    }

    private function envelope(Part|Message $container): string
    {
        $contents = $container->body?->contents() ?? '';
        if ($contents === '' || !\in_array($container->contentType()->mime(), self::ENVELOPE_TYPES, true)) {
            throw new SecurityException('Le contenu n\'est pas un application/pkcs7-mime.');
        }

        return $contents;
    }

    private function failure(string $reason): SecurityException
    {
        $details = [];
        while (($error = openssl_error_string()) !== false) {
            $details[] = $error;
        }

        return new SecurityException($details === [] ? "{$reason}." : "{$reason} : " . end($details));
    }
}
