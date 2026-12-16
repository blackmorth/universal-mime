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
    /**
     * @param int $maxInflatedSize ceiling on the decompressed body, in octets
     */
    public function __construct(private readonly int $maxInflatedSize = Inflater::DEFAULT_LIMIT) {}

    /**
     * @throws \UniversalMime\Exception\SecurityException beyond the ceiling
     */
    public function decode(StreamInterface $encoded): StreamInterface
    {
        // Raw deflate as a fallback: some 3GPP/SIP servers send it without a gzip header.
        $decoded = Inflater::inflate(StreamReader::readAll($encoded), [ZLIB_ENCODING_GZIP, ZLIB_ENCODING_RAW], $this->maxInflatedSize);

        // Invalid data => empty body
        return new MemoryStream($decoded ?? '');
    }
}
