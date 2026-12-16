<?php

declare(strict_types=1);

namespace UniversalMime\Model;

use UniversalMime\Attributes\RFC;

/**
 * message/cpim envelope: CPIM headers (From, To, NS, imdn.Message-ID…) around a
 * MIME content that has its own headers. Carried by SIP MESSAGE or MSRP.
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
