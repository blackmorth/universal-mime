<?php

declare(strict_types=1);

namespace UniversalMime\Reassembly;

use UniversalMime\Attributes\RFC;
use UniversalMime\Model\Header;

/**
 * Sharing of headers between a message/partial and the message it encloses, the same
 * rule serving for splitting and reassembly.
 *
 * @internal
 */
#[RFC([['2046', 'Message Fragmentation and Reassembly (section 5.2.2.1)']])]
final class EnclosedHeaders
{
    private const ENCLOSED = ['subject', 'message-id', 'encrypted', 'mime-version'];

    /** §5.2.2.1 (2) and (3): these headers travel in the enclosed message, the others outside. */
    public static function belongToEnclosedMessage(Header $header): bool
    {
        return str_starts_with($header->lowerName(), 'content-') || \in_array($header->lowerName(), self::ENCLOSED, true);
    }
}
