<?php

declare(strict_types=1);

namespace UniversalMime\Parser;

use UniversalMime\Attributes\RFC;
use UniversalMime\Model\Header;
use UniversalMime\Model\HeaderBag;
use UniversalMime\Wire\Header\RawHeaderBlock;
use UniversalMime\Wire\Header\HeaderCodec;
use UniversalMime\Wire\Header\EncodedWordDecoder;

/**
 * Transforme un RawHeaderBlock unfoldé en HeaderBag immuable.
 * Conforme RFC 5322 : field-name ":" unstructured
 */
#[RFC([
    ['5322', 'Header Field Parsing'],
])]
final class HeaderParser implements HeaderParserInterface
{
    public function __construct(private readonly HeaderCodec $codec = new HeaderCodec())
    {
    }

    public function parse(RawHeaderBlock $block): HeaderBag
    {
        $fields = $block->unfoldedFields();
        $headers = [];

        foreach ($fields as $line) {
            if ($line === '') {
                continue;
            }

            $res = $this->codec->splitField($line);

            $name  = trim($res['name']);
            $value = $res['value'];

            if ($name === '') {
                continue;
            }

            if (!Header::isValidName($name)) {
                continue;
            }

            // Rogné après décodage : un mot encodé qui finit par "_" ne doit pas laisser une
            // espace de fin, qu'une relecture retirerait (valeur différente à chaque passage).
            $headers[] = new Header($name, trim(Header::holdsAddresses($name)
                ? EncodedWordDecoder::decodeAddresses($value)
                : EncodedWordDecoder::decode($value), " \t"));
        }

        return new HeaderBag($headers);
    }
}
