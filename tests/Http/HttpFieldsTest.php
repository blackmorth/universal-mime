<?php

declare(strict_types=1);

namespace UniversalMime\Tests\Http;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UniversalMime\Exception\ParseException;
use UniversalMime\Exception\WriteException;
use UniversalMime\Http\HttpFields;
use UniversalMime\Model\Header;
use UniversalMime\Model\HeaderBag;
use UniversalMime\Model\Message;
use UniversalMime\Model\StartLine;

/**
 * HTTP/2 and HTTP/3 field sections (RFC 9113 §8.2-8.3, RFC 9114 §4.2-4.3), read and written.
 */
final class HttpFieldsTest extends TestCase
{
    public function testRequestPseudoHeadersBecomeTheStartLineAndHost(): void
    {
        $read = HttpFields::read(self::fields([':method', 'GET'], [':scheme', 'http'], [':authority', 'Example.com'], [':path', '/a?b'], ['host', 'example.COM']), '2');

        $this->assertSame('GET /a?b HTTP/2', $read->startLine->raw);
        $this->assertSame('http', $read->startLine->scheme);
        $this->assertSame([['host', 'Example.com']], self::pairs($read->headers), 'Host compared without case, :authority kept');
    }

    public function testConnectNeedsOnlyMethodAndAuthority(): void
    {
        $read = HttpFields::read(self::fields([':method', 'CONNECT'], [':authority', 'proxy.example:443']), '2');

        $this->assertSame('CONNECT proxy.example:443 HTTP/2', $read->startLine->raw);
        $this->assertNull($read->startLine->scheme);
    }

    public function testResponseAndCookiesJoinedOnlyWhenSplit(): void
    {
        $two = HttpFields::read(self::fields([':status', '204'], ['cookie', 'a=1'], ['cookie', 'b=2']), '3');
        $one = HttpFields::read(self::fields([':status', '200'], ['cookie', 'a=1']), '3');

        $this->assertSame('HTTP/3 204', $two->startLine->raw);
        $this->assertSame([['cookie', 'a=1; b=2']], self::pairs($two->headers));
        $this->assertSame([['cookie', 'a=1']], self::pairs($one->headers));
    }

    /**
     * @return iterable<string, list<array{string, string}>>
     */
    public static function invalidSections(): iterable
    {
        $get = [[':method', 'GET'], [':scheme', 'https'], [':path', '/']];
        yield 'status of two digits' => [[':status', '99']];
        yield 'status of four digits' => [[':status', '2000']];
        yield 'status starting with 0' => [[':status', '099']];
        yield 'status and method' => [[':status', '200'], [':method', 'GET']];
        yield 'CONNECT without authority' => [[':method', 'CONNECT'], [':path', '/']];
        yield 'GET without path' => [[':method', 'GET'], [':scheme', 'https']];
        yield 'method with a space' => [[':method', 'G T'], [':scheme', 'https'], [':path', '/']];
        yield 'target with a space' => [[':method', 'GET'], [':scheme', 'https'], [':path', '/a b']];
        yield 'pseudo-header value with a leading space' => [[':method', 'GET'], [':scheme', ' https'], [':path', '/']];
        yield 'te other than trailers' => [...$get, ['te', 'gzip']];
        yield 'value with a final tab' => [...$get, ['a', "b\t"]];
        yield 'upper-case name' => [...$get, ['Accept', '*/*']];
    }

    /**
     * @param array{string, string} ...$fields
     */
    #[DataProvider('invalidSections')]
    public function testInvalidSections(array ...$fields): void
    {
        $this->expectException(ParseException::class);

        HttpFields::read(self::fields(...$fields), '2');
    }

    public function testTeTrailersIsAllowedInAnyCase(): void
    {
        $read = HttpFields::read(self::fields([':status', '200'], ['te', 'Trailers']), '2');

        $this->assertSame([['te', 'Trailers']], self::pairs($read->headers));
    }

    public function testTrailersAreCheckedLikeFields(): void
    {
        $this->assertSame([['grpc-status', '0']], self::pairs(HttpFields::readTrailers(self::fields(['grpc-status', '0']))));

        $this->expectException(ParseException::class);
        HttpFields::readTrailers(self::fields(['Grpc-Status', '0']));
    }

    public function testWritesRequestPseudoHeadersInOrder(): void
    {
        $message = new Message(
            new StartLine(raw: 'GET /x HTTP/1.1', type: 'request', protocol: 'HTTP', version: '1.1', method: 'GET', target: '/x'),
            new HeaderBag([new Header('Host', 'example.com'), new Header('Accept', ' */* '), new Header('TE', 'trailers'), new Header('Connection', 'x-drop'), new Header('X-Drop', '1'), new Header('Te', ' gzip')]),
        );

        $this->assertSame(
            [[':method', 'GET'], [':scheme', 'https'], [':authority', 'example.com'], [':path', '/x'], ['accept', '*/*'], ['te', 'trailers']],
            self::pairs(HttpFields::write($message, $message->headers, 'https')),
        );
    }

    public function testWritesSchemeOfTheStartLineAndStatusOnThreeDigits(): void
    {
        $request = new Message(new StartLine(raw: 'OPTIONS * HTTP/2', type: 'request', protocol: 'HTTP', version: '2', method: 'OPTIONS', target: '*', scheme: 'http'), new HeaderBag([]));
        $response = new Message(StartLine::response('HTTP', '2', 200, ''), new HeaderBag([new Header('A', 'b')]));

        $this->assertSame([[':method', 'OPTIONS'], [':scheme', 'http'], [':path', '*']], self::pairs(HttpFields::write($request, $request->headers, 'https')));
        $this->assertSame([[':status', '200'], ['a', 'b']], self::pairs(HttpFields::write($response, $response->headers, 'https')));
    }

    public function testAbsoluteTargetIsRefused(): void
    {
        $message = new Message(new StartLine(raw: 'GET http://a/ HTTP/1.1', type: 'request', protocol: 'HTTP', version: '1.1', method: 'GET', target: 'http://a/'), new HeaderBag([]));

        $this->expectException(WriteException::class);
        HttpFields::write($message, $message->headers, 'https');
    }

    public function testWrittenPseudoHeadersAreChecked(): void
    {
        $message = new Message(new StartLine(raw: 'GET / HTTP/1.1', type: 'request', protocol: 'HTTP', version: '1.1', method: 'GET', target: '/'), new HeaderBag([new Header('Host', "a\r\nX: 1")]));

        $this->expectException(WriteException::class);
        HttpFields::write($message, $message->headers, 'https');
    }

    /**
     * @param array{string, string} ...$pairs
     * @return list<Header>
     */
    private static function fields(array ...$pairs): array
    {
        return array_values(array_map(static fn(array $pair): Header => new Header($pair[0], $pair[1]), $pairs));
    }

    /**
     * @param iterable<Header> $headers
     * @return list<array{string, string}>
     */
    private static function pairs(iterable $headers): array
    {
        $pairs = [];
        foreach ($headers as $header) {
            $pairs[] = [$header->name, $header->value];
        }

        return $pairs;
    }
}
