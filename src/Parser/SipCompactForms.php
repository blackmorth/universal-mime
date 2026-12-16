<?php

declare(strict_types=1);

namespace UniversalMime\Parser;

use UniversalMime\Attributes\Protocol;
use UniversalMime\Attributes\RFC;
use UniversalMime\Model\Header;
use UniversalMime\Model\HeaderBag;

/**
 * Replaces the compact names of SIP headers ("c", "l"…) with their full name.
 * Both forms are equivalent (RFC 3261 §7.3.3); otherwise a "c: multipart/mixed"
 * would not be recognised as a Content-Type.
 */
#[RFC([
    ['3261', 'SIP Header Field Compact Forms (section 7.3.3)'],
])]
#[Protocol(['SIP'])]
final class SipCompactForms
{
    private const LONG_NAMES = [
        'a' => 'Accept-Contact',
        'b' => 'Referred-By',
        'c' => 'Content-Type',
        'd' => 'Request-Disposition',
        'e' => 'Content-Encoding',
        'f' => 'From',
        'i' => 'Call-ID',
        'j' => 'Reject-Contact',
        'k' => 'Supported',
        'l' => 'Content-Length',
        'm' => 'Contact',
        'o' => 'Event',
        'r' => 'Refer-To',
        's' => 'Subject',
        't' => 'To',
        'u' => 'Allow-Events',
        'v' => 'Via',
        'x' => 'Session-Expires',
        'y' => 'Identity',
    ];

    public static function expand(HeaderBag $headers): HeaderBag
    {
        return new HeaderBag(array_map(
            static function (Header $header): Header {
                $longName = \strlen($header->name) === 1 ? self::LONG_NAMES[$header->lowerName()] ?? null : null;

                return $longName === null ? $header : new Header($longName, $header->value);
            },
            $headers->headers(),
        ));
    }
}
