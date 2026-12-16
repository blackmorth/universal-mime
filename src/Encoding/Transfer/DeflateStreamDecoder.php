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
    /**
     * @param int $maxInflatedSize ceiling on the decompressed body, in octets
     */
    public function __construct(private readonly int $maxInflatedSize = Inflater::DEFAULT_LIMIT) {}

    /**
     * @throws \UniversalMime\Exception\SecurityException beyond the ceiling
     */
    public function decode(StreamInterface $encoded): StreamInterface
    {
        // RFC 9110 §8.4.1.2: some implementations omit the zlib wrapper.
        $decoded = Inflater::inflate(StreamReader::readAll($encoded), [ZLIB_ENCODING_DEFLATE, ZLIB_ENCODING_RAW], $this->maxInflatedSize);

        // Invalid data => empty body
        return new MemoryStream($decoded ?? '');
    }
}
