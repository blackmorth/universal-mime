<?php

declare(strict_types=1);

namespace UniversalMime\Wire\Message;

use UniversalMime\Parser\Stream\StreamInterface;
use UniversalMime\Wire\Header\RawHeaderBlock;

/**
 * Une entité MIME découpée mais pas interprétée : headers bruts et corps encore encodé.
 */
final class RawMessage
{
    public function __construct(
        public readonly RawHeaderBlock $headers,
        public readonly StreamInterface $body,
    ) {
    }
}
