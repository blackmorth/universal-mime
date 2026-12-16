<?php

declare(strict_types=1);

namespace UniversalMime\Tests\Parser;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UniversalMime\Parser\ParserFactory;
use UniversalMime\Parser\Stream\MemoryStream;
use UniversalMime\UniversalMime;

/**
 * A response's body depends on the request method (RFC 9112 §6.3, 1 and 2).
 */
final class ResponseToRequestTest extends TestCase
{
    private const NEXT = "HTTP/1.1 204 No Content\r\n\r\n";

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function bodilessResponses(): iterable
    {
        yield 'HEAD with Content-Length' => ['HEAD', "HTTP/1.1 200 OK\r\nContent-Length: 1234\r\n\r\n"];
        yield 'HEAD with chunked' => ['HEAD', "HTTP/1.1 200 OK\r\nTransfer-Encoding: chunked\r\n\r\n"];
        yield 'HEAD with an error' => ['HEAD', "HTTP/1.1 404 Not Found\r\nContent-Length: 9\r\n\r\n"];
        yield 'successful CONNECT' => ['CONNECT', "HTTP/1.1 200 Connection Established\r\nContent-Length: 5\r\n\r\n"];
        yield 'CONNECT at 299' => ['CONNECT', "HTTP/1.1 299 Odd\r\nContent-Length: 5\r\n\r\n"];
    }

    #[DataProvider('bodilessResponses')]
    public function testResponseHasNoBodyAndTheNextOneIsIntact(string $method, string $response): void
    {
        $stream = new MemoryStream($response . self::NEXT);
        $parser = ParserFactory::message();

        $this->assertSame('', $parser->parseResponse($stream, $method)->body?->contents());
        $this->assertSame(204, $parser->parse($stream)->startLine?->statusCode);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function otherMethods(): iterable
    {
        yield 'GET' => ['GET'];
        yield 'lowercase head is another method' => ['head'];
        yield 'failed CONNECT' => ['CONNECT'];
    }

    #[DataProvider('otherMethods')]
    public function testOtherResponsesKeepTheirBody(string $method): void
    {
        $status = $method === 'CONNECT' ? '407 Proxy Authentication Required' : '200 OK';
        $message = UniversalMime::parseResponse("HTTP/1.1 {$status}\r\nContent-Length: 5\r\n\r\nhello", $method);

        $this->assertSame('hello', $message->body?->contents());
    }

    public function testHintDoesNotApplyToOtherProtocols(): void
    {
        $message = UniversalMime::parseResponse("RTSP/1.0 200 OK\r\nCSeq: 1\r\nContent-Length: 2\r\n\r\nok", 'HEAD');

        $this->assertSame('ok', $message->body?->contents());
    }
}
