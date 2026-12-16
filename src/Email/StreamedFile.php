<?php

declare(strict_types=1);

namespace UniversalMime\Email;

use UniversalMime\Attributes\RFC;
use UniversalMime\Model\Body;
use UniversalMime\Model\Part;
use UniversalMime\Parser\Stream\ResourceStream;

/**
 * Attached file read from disk only when written: with UniversalMime::writeChunks(),
 * it is never loaded whole into memory.
 */
#[RFC([['2183', 'Content-Disposition Header Field'], ['2392', 'Content-ID and Message-ID URLs']])]
final class StreamedFile implements AttachmentSource
{
    public readonly string $name;
    public readonly string $mediaType;

    /**
     * @param ?string $name name shown to the recipient; defaults to the file's name
     * @param ?string $mediaType guessed from the name and the start of the file when missing
     * @throws \RuntimeException unreadable file, or a path that is not a local file
     */
    public function __construct(
        public readonly string $path,
        ?string $name = null,
        ?string $mediaType = null,
    ) {
        // A path coming from a user must not open a URL or a phar archive.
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
