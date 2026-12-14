<?php

declare(strict_types=1);

namespace UniversalMime\Encoding\Transfer;

use UniversalMime\Attributes\RFC;
use UniversalMime\Attributes\TransferEncoding;
use UniversalMime\Exception\WriteException;

#[RFC([
    ['1950', 'ZLIB Compressed Data Format'],
])]
#[TransferEncoding('deflate')]
final class DeflateEncoder implements TransferEncoderInterface
{
    public function encode(string $contents): string
    {
        $encoded = gzcompress($contents);

        return $encoded === false ? throw new WriteException('Compression deflate impossible.') : $encoded;
    }
}
