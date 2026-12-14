<?php

declare(strict_types=1);

namespace UniversalMime\Encoding\Transfer;

use UniversalMime\Attributes\RFC;
use UniversalMime\Attributes\TransferEncoding;
use UniversalMime\Parser\Stream\MemoryStream;
use UniversalMime\Parser\Stream\StreamInterface;
use UniversalMime\Parser\Stream\StreamReader;

#[RFC([
    ['1950', 'ZLIB Compressed Data Format'],
    ['9110', 'HTTP Semantics: Content-Encoding = deflate'],
])]
#[TransferEncoding('deflate')]
final class DeflateStreamDecoder implements TransferDecoderInterface
{
    public function decode(StreamInterface $encoded): StreamInterface
    {
        $compressed = StreamReader::readAll($encoded);

        $decoded = @gzuncompress($compressed);
        if ($decoded === false) {
            // RFC 9110 §8.4.1.2 : des implémentations omettent l'enveloppe zlib
            $decoded = @gzinflate($compressed);
        }

        // Données non valides => corps vide, comme pour gzip
        return new MemoryStream($decoded === false ? '' : $decoded);
    }
}
