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
     * The whole decoded body. The first call consumes the stream, the next ones
     * return the same value: do not mix with a direct read of $stream.
     */
    public function contents(): string
    {
        return $this->contents ??= StreamReader::readAll($this->stream);
    }
}
