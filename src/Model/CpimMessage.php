<?php

declare(strict_types=1);

namespace UniversalMime\Model;

use UniversalMime\Attributes\RFC;

/**
 * Enveloppe message/cpim : des headers CPIM (From, To, NS, imdn.Message-ID…) autour d'un
 * contenu MIME qui a ses propres headers. Transportée par SIP MESSAGE ou MSRP.
 */
#[RFC([
    ['3862', 'Common Presence and Instant Messaging: Message Format'],
])]
final class CpimMessage
{
    public function __construct(
        public readonly HeaderBag $headers,
        public readonly Part $content,
    ) {
    }
}
