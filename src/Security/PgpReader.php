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
 * Ouvre les contenus PGP/MIME. Le PGP "en ligne", collé dans un texte, n'est pas traité.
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
     * Si le contenu est aussi signé, la signature doit être valide.
     */
    public function decrypt(
        Part|Message $container,
        #[\SensitiveParameter]
        string $passphrase = '',
    ): OpenedContent {
        $parts = $container instanceof Message ? $container->parts : $container->children;
        if (
            $container->contentType()->mime() !== 'multipart/encrypted'
            || \count($parts) !== 2
            || $parts[0]->contentType()->mime() !== 'application/pgp-encrypted'
        ) {
            throw new SecurityException('Le contenu n\'est pas un multipart/encrypted PGP.');
        }

        $result = $this->gpg->run(['--decrypt'], $parts[1]->body->contents(), $passphrase);
        if (!$result->isDecrypted()) {
            throw new SecurityException('Déchiffrement PGP impossible.');
        }

        $signers = $result->validSigners();
        if ($result->isSigned() && $signers === []) {
            throw new SecurityException('Contenu PGP déchiffré, mais sa signature est refusée.');
        }

        return new OpenedContent($this->mimeParser->parseEntity(new MemoryStream($result->output)), $signers);
    }

    public function verify(Part|Message $container): OpenedContent
    {
        $parts = SignedParts::of($container, ['application/pgp-signature']);
        $signature = new TemporaryFile($parts->signature);

        $signers = $this->gpg->run(['--verify', $signature->path, '-'], $parts->signedBytes)->validSigners();
        if ($signers === []) {
            throw new SecurityException('Signature PGP refusée.');
        }

        return new OpenedContent($parts->content, $signers);
    }
}
