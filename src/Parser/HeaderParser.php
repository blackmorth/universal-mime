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
 * Turns an unfolded RawHeaderBlock into an immutable HeaderBag.
 * RFC 5322 compliant: field-name ":" unstructured
 */
#[RFC([
    ['5322', 'Header Field Parsing'],
])]
final class HeaderParser implements HeaderParserInterface
{
    public function __construct(private readonly HeaderCodec $codec = new HeaderCodec()) {}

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

            // Almost no value holds an encoded word: the address check is skipped for them.
            // Trimmed after decoding: an encoded word ending with "_" must not leave a
            // trailing space, which a reread would remove (a different value on each pass).
            if (str_contains($value, '=?')) {
                $value = Header::holdsAddresses($name)
                    ? EncodedWordDecoder::decodeAddresses($value)
                    : EncodedWordDecoder::decode($value);
            }
            $headers[] = new Header(Header::sharedName($name), trim($value, " \t"));
        }

        return new HeaderBag($headers);
    }
}
