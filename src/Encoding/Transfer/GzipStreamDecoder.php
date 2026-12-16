<?php

declare(strict_types=1);

namespace UniversalMime\Encoding\Transfer;

use UniversalMime\Attributes\RFC;
use UniversalMime\Attributes\TransferEncoding;
use UniversalMime\Parser\Stream\MemoryStream;
use UniversalMime\Parser\Stream\StreamInterface;
use UniversalMime\Parser\Stream\StreamReader;

#[RFC([
    ['1952', 'GZIP File Format Specification'],
    ['9110', 'HTTP Semantics: Content-Encoding = gzip'],
])]
#[TransferEncoding('gzip')]
#[TransferEncoding('x-gzip')]
final class GzipStreamDecoder implements TransferDecoderInterface
{
    public function decode(StreamInterface $encoded): StreamInterface
    {
        $compressed = StreamReader::readAll($encoded);

        $decoded = @gzdecode($compressed);
        if ($decoded === false) {
            // Fallback: some 3GPP/SIP servers send raw deflate without a gzip header
            $decoded = @gzinflate($compressed);
        }

        // Invalid data => empty body
        return new MemoryStream($decoded === false ? '' : $decoded);
    }
}
