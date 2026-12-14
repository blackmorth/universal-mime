<?php

declare(strict_types=1);

namespace UniversalMime\Encoding\Transfer;

use UniversalMime\Attributes\RFC;
use UniversalMime\Attributes\TransferEncoding;

#[RFC([
    ['2045', 'MIME Base64 Content-Transfer-Encoding (section 6.8)'],
])]
#[TransferEncoding('base64')]
final class Base64Encoder implements TransferEncoderInterface
{
    private const MAX_LINE_LENGTH = 76;

    public function encode(string $contents): string
    {
        return rtrim(chunk_split(base64_encode($contents), self::MAX_LINE_LENGTH, "\r\n"), "\r\n");
    }
}
