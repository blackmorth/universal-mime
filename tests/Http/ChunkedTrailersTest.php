<?php

declare(strict_types=1);

namespace UniversalMime\Tests\Http;

use PHPUnit\Framework\TestCase;
use UniversalMime\Exception\WriteException;
use UniversalMime\Model\Body;
use UniversalMime\Model\Header;
use UniversalMime\Model\HeaderBag;
use UniversalMime\Model\Message;
use UniversalMime\Model\StartLine;
use UniversalMime\Parser\ParserFactory;
use UniversalMime\Parser\Stream\MemoryStream;
use UniversalMime\UniversalMime;

/**
 * HTTP/1.1 trailer section after the last chunk (RFC 9112 §7.1.2, RFC 9110 §6.5).
 */
final class ChunkedTrailersTest extends TestCase
{
    private const NEXT = "GET /next HTTP/1.1\r\nHost: example.com\r\n\r\n";

    public function testAnnouncedTrailersAreKeptAndTheNextMessageIsIntact(): void
    {
        $stream = new MemoryStream(
            "HTTP/1.1 200 OK\r\nTransfer-Encoding: chunked\r\nTrailer: Digest, Expires\r\n\r\n"
            . "5\r\nhello\r\n6\r\n world\r\n0\r\nDigest: sha-256=abc\r\nExpires: never\r\n folded\r\n\r\n"
            . self::NEXT,
        );
        $parser = ParserFactory::message();

        $message = $parser->parse($stream);

        $this->assertSame('hello world', $message->body?->contents());
        $this->assertSame('sha-256=abc', $message->trailers?->get('digest')?->value);
        $this->assertSame('never folded', $message->trailers->get('Expires')?->value);
        $this->assertSame('/next', $parser->parse($stream)->startLine?->target);
    }

    public function testUnannouncedTrailersAreSkippedAndTheBodyStaysStreamed(): void
    {
        $stream = new MemoryStream(
            "HTTP/1.1 200 OK\r\nTransfer-Encoding: chunked\r\n\r\n3\r\nabc\r\n0\r\nX-Late: 1\r\n\r\n" . self::NEXT,
        );
        $parser = ParserFactory::message();

        $message = $parser->parse($stream);

        $this->assertNull($message->trailers);
        $this->assertFalse($message->body?->isBuffered());
        $this->assertSame('abc', $message->body->contents());
        $this->assertSame('/next', $parser->parse($stream)->startLine?->target);
    }

    public function testAnnouncedButAbsentTrailersGiveAnEmptySection(): void
    {
        $message = UniversalMime::parse(
            "HTTP/1.1 200 OK\r\nTransfer-Encoding: chunked\r\nTrailer: Digest\r\n\r\n0\r\n\r\n",
        );

        $this->assertSame('', $message->body?->contents());
        $this->assertCount(0, $message->trailers ?? []);
    }

    public function testMultipartBodyWithTrailers(): void
    {
        $multipart = "--b\r\nContent-Type: text/plain\r\n\r\none\r\n--b--\r\n";
        $message = UniversalMime::parse(
            "HTTP/1.1 200 OK\r\nContent-Type: multipart/mixed; boundary=b\r\nTransfer-Encoding: chunked\r\nTrailer: X-Count\r\n\r\n"
            . dechex(\strlen($multipart)) . "\r\n{$multipart}\r\n0\r\nX-Count: 1\r\n\r\n",
        );

        $this->assertSame('one', $message->parts[0]->body->contents());
        $this->assertSame('1', $message->trailers?->get('X-Count')?->value);
    }

    public function testTrailersAreWrittenAfterTheLastChunkAndReadBack(): void
    {
        $written = UniversalMime::write($this->chunkedResponse(new HeaderBag([new Header('Digest', 'sha-256=abc')])));

        $this->assertStringEndsWith("\r\n3\r\nabc\r\n0\r\nDigest: sha-256=abc\r\n\r\n", $written);
        $this->assertSame('sha-256=abc', UniversalMime::parse($written)->trailers?->get('Digest')?->value);
    }

    public function testWithoutTrailersTheLastChunkIsBare(): void
    {
        $this->assertStringEndsWith("\r\n3\r\nabc\r\n0\r\n\r\n", UniversalMime::write($this->chunkedResponse(null)));
    }

    public function testTrailersAreCheckedLikeHeaders(): void
    {
        $this->expectException(WriteException::class);

        UniversalMime::write($this->chunkedResponse(new HeaderBag([new Header('X-Bad', "a\r\nInjected: 1")])));
    }

    private function chunkedResponse(?HeaderBag $trailers): Message
    {
        return new Message(
            StartLine::response('HTTP', '1.1', 200, 'OK'),
            new HeaderBag([new Header('Transfer-Encoding', 'chunked'), new Header('Trailer', 'Digest')]),
            Body::fromString('abc'),
            trailers: $trailers,
        );
    }
}
