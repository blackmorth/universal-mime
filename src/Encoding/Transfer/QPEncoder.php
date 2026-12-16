<?php

declare(strict_types=1);

namespace UniversalMime\Encoding\Transfer;

use UniversalMime\Attributes\RFC;
use UniversalMime\Attributes\TransferEncoding;

#[RFC([
    ['2045', 'MIME Quoted-Printable Encoding (section 6.7)'],
])]
#[TransferEncoding('quoted-printable')]
final class QPEncoder implements TransferEncoderInterface
{
    public function encode(string $contents): string
    {
        $encoded = quoted_printable_encode($contents);

        // PHP protects the space before a CRLF but not at the very end of the data, where
        // the decoder must remove it. The soft line break keeps the line under 76.
        if (str_ends_with($encoded, ' ')) {
            return substr($encoded, 0, -1) . "=\r\n=20";
        }

        return $encoded;
    }
}
