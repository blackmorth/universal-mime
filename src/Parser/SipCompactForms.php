<?php

declare(strict_types=1);

namespace UniversalMime\Parser;

use UniversalMime\Attributes\Protocol;
use UniversalMime\Attributes\RFC;
use UniversalMime\Model\Header;
use UniversalMime\Model\HeaderBag;

/**
 * Remplace les noms abrégés des headers SIP ("c", "l"…) par leur nom complet.
 * Les deux formes sont équivalentes (RFC 3261 §7.3.3) ; sans cela, un "c: multipart/mixed"
 * ne serait pas reconnu comme un Content-Type.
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
            $headers->headers()
        ));
    }
}
