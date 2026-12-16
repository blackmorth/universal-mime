<?php

declare(strict_types=1);

namespace UniversalMime\Tests\Encoding\Transfer;

use PHPUnit\Framework\TestCase;
use UniversalMime\Encoding\Transfer\DeflateStreamDecoder;
use UniversalMime\Encoding\Transfer\GzipStreamDecoder;
use UniversalMime\Encoding\Transfer\Inflater;
use UniversalMime\Encoding\Transfer\TransferEncodingRegistry;
use UniversalMime\Exception\SecurityException;
use UniversalMime\Parser\ParserFactory;
use UniversalMime\Parser\Stream\MemoryStream;

final class InflaterTest extends TestCase
{
    public function testReadsEachFormatAndItsFallback(): void
    {
        $text = str_repeat('compressible ', 1000);

        $this->assertSame($text, Inflater::inflate(gzencode($text) ?: '', [ZLIB_ENCODING_GZIP, ZLIB_ENCODING_RAW], 1 << 20));
        $this->assertSame($text, Inflater::inflate(gzdeflate($text) ?: '', [ZLIB_ENCODING_GZIP, ZLIB_ENCODING_RAW], 1 << 20));
        $this->assertSame($text, Inflater::inflate(gzcompress($text) ?: '', [ZLIB_ENCODING_DEFLATE, ZLIB_ENCODING_RAW], 1 << 20));
    }

    public function testTrailingOctetsAreIgnoredAndTruncatedDataRejected(): void
    {
        $compressed = gzencode('hello') ?: '';

        $this->assertSame('hello', Inflater::inflate($compressed . 'garbage', [ZLIB_ENCODING_GZIP], 100));
        $this->assertNull(Inflater::inflate(substr($compressed, 0, -12), [ZLIB_ENCODING_GZIP], 100));
        $this->assertNull(Inflater::inflate('not compressed', [ZLIB_ENCODING_GZIP, ZLIB_ENCODING_RAW], 100));
    }

    public function testBombIsStoppedAtTheCeiling(): void
    {
        $bomb = gzencode(str_repeat("\0", 1 << 20)) ?: '';

        $this->expectException(SecurityException::class);
        (new GzipStreamDecoder(maxInflatedSize: 1 << 16))->decode(new MemoryStream($bomb));
    }

    public function testCeilingIsInclusive(): void
    {
        $this->assertSame('12345', Inflater::inflate(gzencode('12345') ?: '', [ZLIB_ENCODING_GZIP], 5));

        $this->expectException(SecurityException::class);
        Inflater::inflate(gzencode('123456') ?: '', [ZLIB_ENCODING_GZIP], 5);
    }

    public function testWithDecoderLeavesTheRegistryAsItWas(): void
    {
        $defaults = TransferEncodingRegistry::withDefaults();
        $custom = new GzipStreamDecoder(maxInflatedSize: 10);

        $this->assertSame($custom, $defaults->withDecoder($custom)->get('X-GZIP'));
        $this->assertNotSame($custom, $defaults->get('gzip'));
    }

    public function testCeilingIsSetThroughTheRegistry(): void
    {
        $registry = TransferEncodingRegistry::withDefaults()->withDecoder(new DeflateStreamDecoder(maxInflatedSize: 10));
        $message = "HTTP/1.1 200 OK\r\nContent-Encoding: deflate\r\nContent-Length: %d\r\n\r\n%s";
        $body = gzcompress(str_repeat('a', 100)) ?: '';

        $this->assertSame(
            str_repeat('a', 100),
            ParserFactory::message()->parse(new MemoryStream(\sprintf($message, \strlen($body), $body)))->body?->contents(),
        );

        $this->expectException(SecurityException::class);
        ParserFactory::message($registry)->parse(new MemoryStream(\sprintf($message, \strlen($body), $body)));
    }
}
