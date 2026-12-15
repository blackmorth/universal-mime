<?php

declare(strict_types=1);

namespace UniversalMime\Reassembly;

use UniversalMime\Attributes\RFC;
use UniversalMime\Model\Header;

/**
 * Partage des headers entre un message/partial et le message qu'il enferme, la même
 * règle servant au découpage et au réassemblage.
 *
 * @internal
 */
#[RFC([['2046', 'Message Fragmentation and Reassembly (section 5.2.2.1)']])]
final class EnclosedHeaders
{
    private const ENCLOSED = ['subject', 'message-id', 'encrypted', 'mime-version'];

    /** §5.2.2.1 (2) et (3) : ces headers voyagent dans le message enfermé, les autres dehors. */
    public static function belongToEnclosedMessage(Header $header): bool
    {
        return str_starts_with($header->lowerName(), 'content-') || \in_array($header->lowerName(), self::ENCLOSED, true);
    }
}
