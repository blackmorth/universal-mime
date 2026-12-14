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

        // PHP protège l'espace avant un CRLF mais pas en toute fin de données, où le
        // décodeur doit le supprimer. Le saut de ligne souple garde la ligne sous 76.
        if (str_ends_with($encoded, ' ')) {
            return substr($encoded, 0, -1) . "=\r\n=20";
        }

        return $encoded;
    }
}
