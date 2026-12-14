<?php

declare(strict_types=1);

namespace UniversalMime\Security;

use UniversalMime\Attributes\RFC;
use UniversalMime\Exception\SecurityException;
use UniversalMime\Model\Message;
use UniversalMime\Model\Part;

/**
 * Les deux parties d'un multipart/signed : le contenu tel que signé, et la signature.
 *
 * @internal
 */
#[RFC([
    ['1847', 'Security Multiparts for MIME: multipart/signed'],
])]
final class SignedParts
{
    private function __construct(
        public readonly Part $content,
        public readonly string $signedBytes,
        public readonly string $signature,
    ) {
    }

    /**
     * @param string[] $signatureTypes
     */
    public static function of(Part|Message $container, array $signatureTypes): self
    {
        $parts = $container instanceof Message ? $container->parts : $container->children;

        if ($container->contentType()->mime() !== 'multipart/signed' || \count($parts) !== 2) {
            throw new SecurityException('Le contenu n\'est pas un multipart/signed à deux parties.');
        }

        [$content, $signature] = array_values($parts);
        if ($content->raw === null || !\in_array($signature->contentType()->mime(), $signatureTypes, true)) {
            throw new SecurityException('Type de signature inattendu, ou octets signés perdus.');
        }

        // La signature porte sur des lignes en CRLF, que des relais réécrivent en LF.
        $bytes = str_contains($content->raw, "\r\n") ? $content->raw : str_replace("\n", "\r\n", $content->raw);

        return new self($content, $bytes, $signature->body->contents());
    }
}
