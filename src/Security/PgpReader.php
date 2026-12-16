<?php

declare(strict_types=1);

namespace UniversalMime\Security;

use UniversalMime\Model\Entity;
use UniversalMime\Attributes\RFC;
use UniversalMime\Exception\SecurityException;
use UniversalMime\Parser\MimeParser;
use UniversalMime\Parser\Stream\MemoryStream;
use UniversalMime\UniversalMime;

/**
 * Opens PGP/MIME content. "Inline" PGP, pasted into a text, is not handled.
 */
#[RFC([
    ['3156', 'MIME Security with OpenPGP'],
])]
final class PgpReader
{
    private readonly MimeParser $mimeParser;

    public function __construct(private readonly GpgCommand $gpg, ?MimeParser $mimeParser = null)
    {
        $this->mimeParser = $mimeParser ?? UniversalMime::defaultParser();
    }

    /**
     * If the content is also signed, the signature must be valid.
     */
    public function decrypt(
        Entity $container,
        #[\SensitiveParameter]
        string $passphrase = '',
    ): OpenedContent {
        $parts = $container->bodyParts();
        if (
            $container->contentType()->mime() !== 'multipart/encrypted'
            || \count($parts) !== 2
            || $parts[0]->contentType()->mime() !== 'application/pgp-encrypted'
        ) {
            throw new SecurityException('The content is not a PGP multipart/encrypted.');
        }

        $result = $this->gpg->run(['--decrypt'], $parts[1]->body->contents(), $passphrase);
        if (!$result->isDecrypted()) {
            throw new SecurityException('PGP decryption failed.');
        }

        $signers = $result->validSigners();
        if ($result->isSigned() && $signers === []) {
            throw new SecurityException('PGP content decrypted, but its signature is rejected.');
        }

        return new OpenedContent($this->mimeParser->parseEntity(new MemoryStream($result->output)), $signers);
    }

    public function verify(Entity $container): OpenedContent
    {
        $parts = SignedParts::of($container, ['application/pgp-signature']);
        $signature = new TemporaryFile($parts->signature);

        $signers = $this->gpg->run(['--verify', $signature->path, '-'], $parts->signedBytes)->validSigners();
        if ($signers === []) {
            throw new SecurityException('PGP signature rejected.');
        }

        return new OpenedContent($parts->content, $signers);
    }
}
