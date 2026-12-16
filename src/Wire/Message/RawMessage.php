<?php

declare(strict_types=1);

namespace UniversalMime\Wire\Message;

use UniversalMime\Parser\Stream\MemoryStream;
use UniversalMime\Wire\Header\RawHeaderBlock;

/**
 * A MIME entity split but not interpreted: raw headers and still-encoded body.
 */
final class RawMessage
{
    public function __construct(
        public readonly RawHeaderBlock $headers,
        public readonly MemoryStream $body,
    ) {
    }

    /**
     * The exact octets of the entity, as received.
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
