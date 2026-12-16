<?php

declare(strict_types=1);

namespace UniversalMime\Email;

use UniversalMime\Attributes\RFC;
use UniversalMime\Model\Body;
use UniversalMime\Model\Part;

/**
 * File to attach to an email, or to display in its HTML.
 */
#[RFC([
    ['2183', 'Content-Disposition Header Field'],
    ['2392', 'Content-ID and Message-ID URLs'],
])]
final class AttachedFile implements AttachmentSource
{
    public readonly string $mediaType;

    /**
     * @param ?string $mediaType guessed from the name and content when missing
     */
    public function __construct(
        public readonly string $contents,
        public readonly string $name,
        ?string $mediaType = null,
    ) {
        $this->mediaType = $mediaType ?? MediaTypeGuesser::guess($name, $contents);
    }

    /**
     * @param ?string $name name shown to the recipient; defaults to the file's name
     */
    public static function fromPath(string $path, ?string $name = null, ?string $mediaType = null): self
    {
        // A path coming from a user must not open a URL or a phar archive.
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
