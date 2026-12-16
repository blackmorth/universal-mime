<?php

declare(strict_types=1);

namespace UniversalMime\Tests\Psr7;

use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UniversalMime\Encoding\Transfer\IdentityStreamDecoder;
use UniversalMime\Encoding\Transfer\TransferEncodingRegistry;
use UniversalMime\Http\Http2Reader;
use UniversalMime\Http\Http2Writer;
use UniversalMime\Parser\ParserFactory;
use UniversalMime\Psr7\Psr7Converter;
use UniversalMime\UniversalMime;

final class Psr7ConverterTest extends TestCase
{
    private Psr7Converter $converter;

    protected function setUp(): void
    {
        $factory = new Psr17Factory();
        $this->converter = new Psr7Converter($factory, $factory, $factory);
    }

    public function testRequestKeepsItsTargetAndComesBackTheSame(): void
    {
        $raw = "POST /upload?x=1 HTTP/1.1\r\nHost: example.com\r\nContent-Type: text/plain\r\nContent-Length: 5\r\n\r\nhello";
        $message = UniversalMime::parse($raw);

        $request = $this->converter->toPsrRequest($message);

        $this->assertSame('POST', $request->getMethod());
        $this->assertSame('https://example.com/upload?x=1', (string) $request->getUri());
        $this->assertSame('/upload?x=1', $request->getRequestTarget());
        $this->assertSame('1.1', $request->getProtocolVersion());
        $this->assertSame('text/plain', $request->getHeaderLine('Content-Type'));
        $this->assertSame('hello', (string) $request->getBody());
        $this->assertSame(UniversalMime::write($message), UniversalMime::write($this->converter->fromPsr($request)));
    }

    public function testCompressedBodyIsSentCompressedAndReadDecoded(): void
    {
        $gzip = gzencode('a compressed body') ?: '';
        $message = UniversalMime::parse("HTTP/1.1 200 OK\r\nContent-Encoding: gzip\r\nContent-Length: " . \strlen($gzip) . "\r\n\r\n" . $gzip);

        $response = $this->converter->toPsrResponse($message);
        $body = (string) $response->getBody();

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('OK', $response->getReasonPhrase());
        $this->assertSame('a compressed body', gzdecode($body));
        $this->assertSame((string) \strlen($body), $response->getHeaderLine('Content-Length'));
        $this->assertSame('a compressed body', $this->converter->fromPsr($response)->body?->contents());
    }

    public function testChunkedFramingIsLeftToTheClient(): void
    {
        $message = UniversalMime::parse("HTTP/1.1 200 OK\r\nTransfer-Encoding: chunked\r\n\r\n5\r\nhello\r\n0\r\n\r\n");

        $response = $this->converter->toPsrResponse($message);

        $this->assertFalse($response->hasHeader('Transfer-Encoding'));
        $this->assertSame('hello', (string) $response->getBody());
    }

    public function testMultipartBodyIsWrittenAndSplitBack(): void
    {
        $raw = "POST /form HTTP/1.1\r\nHost: example.com\r\nContent-Type: multipart/form-data; boundary=b\r\nContent-Length: 125\r\n\r\n"
            . "--b\r\nContent-Disposition: form-data; name=\"a\"\r\n\r\n1\r\n"
            . "--b\r\nContent-Disposition: form-data; name=\"b\"\r\n\r\n2\r\n--b--\r\n";

        $request = $this->converter->toPsrRequest(UniversalMime::parse($raw));
        $back = $this->converter->fromPsr($request);

        $this->assertStringContainsString("name=\"b\"\r\n\r\n2\r\n--b--", (string) $request->getBody());
        $this->assertCount(2, $back->parts);
        $this->assertSame('2', $back->parts[1]->body->contents());
    }

    public function testAsteriskFormAndHostlessTargetsAreKept(): void
    {
        $request = $this->converter->toPsrRequest(UniversalMime::parse("OPTIONS * HTTP/1.1\r\nHost: example.com\r\n\r\n"));
        $proxied = $this->converter->toPsrRequest(UniversalMime::parse("GET http://example.org/a HTTP/1.1\r\n\r\n"), 'http');

        $this->assertSame('*', $request->getRequestTarget());
        $this->assertSame('http://example.org/a', (string) $proxied->getUri());
    }

    public function testWithoutHostTheTargetIsTheUri(): void
    {
        $request = $this->converter->toPsrRequest(UniversalMime::parse("GET /a HTTP/1.0\r\n\r\n"));

        $this->assertSame('/a', (string) $request->getUri());
        $this->assertSame('1.0', $request->getProtocolVersion());
    }

    public function testHttp2RequestNamesItsOwnScheme(): void
    {
        $sent = (new Http2Writer())->write(UniversalMime::parse("GET /a HTTP/1.1\r\nHost: example.com\r\n\r\n"), 1, 'http');
        $received = (new Http2Reader())->feed("PRI * HTTP/2.0\r\n\r\nSM\r\n\r\n" . $sent);

        $this->assertSame('http://example.com/a', (string) $this->converter->toPsrRequest($received[0]->message)->getUri());
    }

    public function testRepeatedHeaderKeepsItsFirstSpellingAndEveryValue(): void
    {
        $request = $this->converter->toPsrRequest(UniversalMime::parse("GET / HTTP/1.1\r\nHost: a\r\nX-Trace: 1\r\nx-trace: 2\r\n\r\n"));

        $this->assertSame(['1', '2'], $request->getHeader('X-Trace'));
        $this->assertArrayHasKey('X-Trace', $request->getHeaders());
    }

    public function testLengthFollowsTheBodySentExceptForAResponseWithout(): void
    {
        // A body shorter than announced is accepted on reading (README, Limits).
        $request = $this->converter->toPsrRequest(UniversalMime::parse("POST /a HTTP/1.1\r\nHost: a\r\nContent-Length: 5\r\n\r\n"));
        // A response to HEAD announces the length of a body it does not carry.
        $response = $this->converter->toPsrResponse(UniversalMime::parse("HTTP/1.1 200 OK\r\nContent-Length: 42\r\n\r\n"));

        $this->assertSame('0', $request->getHeaderLine('Content-Length'));
        $this->assertSame('42', $response->getHeaderLine('Content-Length'));
    }

    public function testParserIsTheOneGiven(): void
    {
        $factory = new Psr17Factory();
        $withoutGzip = ParserFactory::message(new TransferEncodingRegistry([IdentityStreamDecoder::class]));
        $converter = new Psr7Converter($factory, $factory, $factory, parser: $withoutGzip);
        $gzip = gzencode('kept compressed') ?: '';

        $this->assertSame($gzip, $converter->fromPsr(new Response(200, ['Content-Encoding' => 'gzip'], $gzip))->body?->contents());
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function mismatches(): array
    {
        return [
            'RTSP request' => ["DESCRIBE rtsp://example.com/a RTSP/2.0\r\nCSeq: 1\r\n\r\n", 'toPsrRequest'],
            'RTSP response' => ["RTSP/2.0 200 OK\r\nCSeq: 1\r\n\r\n", 'toPsrResponse'],
            'SIP request' => ["INVITE sip:bob@example.com SIP/2.0\r\nCall-ID: a\r\n\r\n", 'toPsrRequest'],
            'HTTP response as a request' => ["HTTP/1.1 200 OK\r\n\r\n", 'toPsrRequest'],
            'HTTP request as a response' => ["GET / HTTP/1.1\r\nHost: a\r\n\r\n", 'toPsrResponse'],
            'email' => ["Subject: hi\r\n\r\nbody", 'toPsrResponse'],
            'email as a request' => ["Subject: hi\r\n\r\nbody", 'toPsrRequest'],
        ];
    }

    #[DataProvider('mismatches')]
    public function testOtherMessagesAreRefused(string $raw, string $conversion): void
    {
        $message = UniversalMime::parse($raw);

        $this->expectException(\InvalidArgumentException::class);
        $conversion === 'toPsrRequest' ? $this->converter->toPsrRequest($message) : $this->converter->toPsrResponse($message);
    }
}
