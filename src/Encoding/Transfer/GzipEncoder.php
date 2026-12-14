<?php

declare(strict_types=1);

namespace UniversalMime\Encoding\Transfer;

use UniversalMime\Attributes\RFC;
use UniversalMime\Attributes\TransferEncoding;
use UniversalMime\Exception\WriteException;

#[RFC([
    ['1952', 'GZIP File Format Specification'],
])]
#[TransferEncoding('gzip')]
#[TransferEncoding('x-gzip')]
final class GzipEncoder implements TransferEncoderInterface
{
    public function encode(string $contents): string
    {
        $encoded = gzencode($contents);

        return $encoded === false ? throw new WriteException('Compression gzip impossible.') : $encoded;
    }
}
