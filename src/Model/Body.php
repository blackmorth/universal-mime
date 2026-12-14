<?php

declare(strict_types=1);

namespace UniversalMime\Model;

use UniversalMime\Parser\Stream\MemoryStream;
use UniversalMime\Parser\Stream\StreamInterface;
use UniversalMime\Parser\Stream\StreamReader;

final class Body
{
    private ?string $contents;

    public function __construct(
        public readonly StreamInterface $stream,
        public readonly ?string $cached = null, // buffer optionnel
    ) {
        $this->contents = $cached;
    }

    public static function fromString(string $contents): self
    {
        return new self(new MemoryStream($contents), $contents);
    }

    public function isBuffered(): bool
    {
        return $this->cached !== null;
    }

    /**
     * Le corps décodé en entier. Le premier appel consomme le flux, les suivants
     * rendent la même valeur : à ne pas mélanger avec une lecture directe de $stream.
     */
    public function contents(): string
    {
        return $this->contents ??= StreamReader::readAll($this->stream);
    }
}
