<?php

declare(strict_types=1);

namespace UniversalMime\Wire\Message;

use UniversalMime\Parser\Stream\MemoryStream;
use UniversalMime\Wire\Header\RawHeaderBlock;

/**
 * Une entité MIME découpée mais pas interprétée : headers bruts et corps encore encodé.
 */
final class RawMessage
{
    public function __construct(
        public readonly RawHeaderBlock $headers,
        public readonly MemoryStream $body,
    ) {
    }

    /**
     * Les octets exacts de l'entité, tels que reçus.
     */
    public function bytes(): string
    {
        $bytes = '';
        foreach ($this->headers->rawLines() as $line) {
            $bytes .= $line->raw;
        }

        return $bytes . $this->body->getContents();
    }
}
