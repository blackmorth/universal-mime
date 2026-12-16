<?php

declare(strict_types=1);

namespace UniversalMime\Email;

use UniversalMime\Attributes\RFC;
use UniversalMime\Model\Body;
use UniversalMime\Model\Part;

/**
 * Fichier à joindre à un email, ou à afficher dans son HTML.
 */
#[RFC([
    ['2183', 'Content-Disposition Header Field'],
    ['2392', 'Content-ID and Message-ID URLs'],
])]
final class AttachedFile implements AttachmentSource
{
    public readonly string $mediaType;

    /**
     * @param ?string $mediaType deviné d'après le nom et le contenu s'il manque
     */
    public function __construct(
        public readonly string $contents,
        public readonly string $name,
        ?string $mediaType = null,
    ) {
        $this->mediaType = $mediaType ?? MediaTypeGuesser::guess($name, $contents);
    }

    /**
     * @param ?string $name nom montré au destinataire ; par défaut celui du fichier
     */
    public static function fromPath(string $path, ?string $name = null, ?string $mediaType = null): self
    {
        // Un chemin venu d'un utilisateur ne doit pas ouvrir d'URL ni d'archive phar.
        $contents = !str_contains($path, '://') && is_file($path) ? @file_get_contents($path) : false;
        if ($contents === false) {
            throw new \RuntimeException("Fichier illisible : {$path}");
        }

        return new self($contents, $name ?? basename($path), $mediaType);
    }

    public function fileName(): string
    {
        return $this->name;
    }

    public function asAttachment(): Part
    {
        return Part::attachment($this->contents, $this->name, $this->mediaType);
    }

    public function asInline(string $contentId): Part
    {
        return Part::inline(Body::fromString($this->contents), $this->name, $this->mediaType, $contentId);
    }
}
