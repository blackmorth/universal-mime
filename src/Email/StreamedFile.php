<?php

declare(strict_types=1);

namespace UniversalMime\Email;

use UniversalMime\Attributes\RFC;
use UniversalMime\Model\Body;
use UniversalMime\Model\Part;
use UniversalMime\Parser\Stream\ResourceStream;

/**
 * Fichier joint lu sur le disque seulement à l'écriture : avec UniversalMime::writeChunks(),
 * il n'est jamais chargé en entier en mémoire.
 */
#[RFC([['2183', 'Content-Disposition Header Field'], ['2392', 'Content-ID and Message-ID URLs']])]
final class StreamedFile implements AttachmentSource
{
    public readonly string $name;
    public readonly string $mediaType;

    /**
     * @param ?string $name nom montré au destinataire ; par défaut celui du fichier
     * @param ?string $mediaType deviné d'après le nom et le début du fichier s'il manque
     * @throws \RuntimeException fichier illisible, ou chemin qui n'est pas un fichier local
     */
    public function __construct(
        public readonly string $path,
        ?string $name = null,
        ?string $mediaType = null,
    ) {
        // Un chemin venu d'un utilisateur ne doit pas ouvrir d'URL ni d'archive phar.
        if (str_contains($path, '://') || !is_file($path) || !is_readable($path)) {
            throw new \RuntimeException("Fichier illisible : {$path}");
        }
        $this->name = $name ?? basename($path);
        $this->mediaType = $mediaType ?? MediaTypeGuesser::guessFile($path, $this->name);
    }

    public function fileName(): string
    {
        return $this->name;
    }

    public function asAttachment(): Part
    {
        return Part::attachment($this->body(), $this->name, $this->mediaType);
    }

    public function asInline(string $contentId): Part
    {
        return Part::inline($this->body(), $this->name, $this->mediaType, $contentId);
    }

    private function body(): Body
    {
        $handle = @fopen($this->path, 'rb');
        if ($handle === false) {
            throw new \RuntimeException("Fichier illisible : {$this->path}");
        }

        return new Body(new ResourceStream($handle));
    }
}
