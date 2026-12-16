<?php

declare(strict_types=1);

namespace UniversalMime\Tests\Http;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UniversalMime\Exception\ParseException;
use UniversalMime\Exception\WriteException;
use UniversalMime\Http\Compression\HpackEncoder;
use UniversalMime\Http\Http2Frame;
use UniversalMime\Http\Http2Reader;
use UniversalMime\Http\Http2Writer;
use UniversalMime\Http\Http3Reader;
use UniversalMime\Http\Http3Writer;
use UniversalMime\Model\Body;
use UniversalMime\Model\Header;
use UniversalMime\Model\HeaderBag;
use UniversalMime\Model\Message;
use UniversalMime\Model\Part;
use UniversalMime\Model\StartLine;
use UniversalMime\UniversalMime;

final class HttpFramingTest extends TestCase
{
    public function testHttp2ReceivedByteByByte(): void
    {
        $bytes = Http2Writer::PREFACE . Http2Writer::settings([2 => 0]) . (new Http2Writer())->write($this->upload(), 1);
        $reader = new Http2Reader();

        $received = [];
        foreach (str_split($bytes, 1) as $byte) {
            array_push($received, ...$reader->feed($byte));
        }

        $this->assertCount(1, $received);
        $this->assertTrue($reader->isIdle());
        $this->assertSame(1, $received[0]->streamId);
        $this->assertUpload($received[0]->message, '2');
    }

    public function testHttp3(): void
    {
        $message = (new Http3Reader())->read(0, (new Http3Writer())->write($this->upload()));

        $this->assertNotNull($message);
        $this->assertUpload($message, '3');
    }

    public function testReceivedMessageCanBeWrittenAsHttp1(): void
    {
        $raw = "POST /a HTTP/1.1\r\nHost: example.com\r\nContent-Length: 2\r\n\r\nhi";
        $received = (new Http2Reader())->feed((new Http2Writer())->write(UniversalMime::parse($raw), 1))[0]->message;
        $written = UniversalMime::write(new Message(
            StartLine::request('POST', '/a', 'HTTP', '1.1'),
            $received->headers,
            $received->body,
        ));

        $this->assertSame(strtolower($raw), strtolower($written));
    }

    public function testInterleavedResponsesEarlyHintsPaddingAndLongHeaders(): void
    {
        $hpack = new HpackEncoder();
        $early = $hpack->encode([new Header(':status', '103'), new Header('link', '</a.css>')]);
        $long = new Message(
            StartLine::response('HTTP', '2', 200, ''),
            new HeaderBag([new Header('X-Long', str_repeat('é', 20000))]),
            Body::fromString('first'),
        );
        $padded = new Http2Frame(Http2Frame::DATA, Http2Frame::PADDED | Http2Frame::END_STREAM, 3, "\x02ok\0\0");

        $received = (new Http2Reader())->feed(
            (new Http2Frame(Http2Frame::HEADERS, Http2Frame::END_HEADERS, 1, $early))->toBytes()
            . (new Http2Frame(
                Http2Frame::HEADERS,
                Http2Frame::END_HEADERS | Http2Frame::PRIORITY,
                3,
                "\0\0\0\0\0" . $hpack->encode([new Header(':status', '404')]),
            ))->toBytes()
            . (new Http2Writer())->write($long, 1)
            . (new Http2Frame(0x6, 0, 0, '12345678'))->toBytes()
            . $padded->toBytes(),
        );

        $this->assertSame([1, 3], array_column($received, 'streamId'));
        $this->assertSame(40000, \strlen($received[0]->message->headers->get('x-long')->value ?? ''));
        $this->assertSame(404, $received[1]->message->startLine?->statusCode);
        $this->assertSame('ok', $received[1]->message->body?->contents());
    }

    public function testTrailers(): void
    {
        $message = new Message(
            StartLine::response('HTTP', '2', 200, ''),
            new HeaderBag([new Header('content-type', 'application/grpc')]),
            Body::fromString('x'),
            trailers: new HeaderBag([new Header('Grpc-Status', '0')]),
        );

        $http2 = (new Http2Reader())->feed((new Http2Writer())->write($message, 1))[0]->message;
        $http3 = (new Http3Reader())->read(0, (new Http3Writer())->write($message));

        $this->assertSame('0', $http2->trailers?->get('grpc-status')?->value);
        $this->assertSame('0', $http3?->trailers?->get('grpc-status')?->value);
    }

    /**
     * @param array<int, array{string, string}> $fields
     */
    #[DataProvider('malformedFields')]
    public function testRejectsMalformedFields(array $fields): void
    {
        $block = (new HpackEncoder())->encode(array_map(static fn(array $f): Header => new Header(...$f), $fields));
        $flags = Http2Frame::END_HEADERS | Http2Frame::END_STREAM;

        $this->expectException(ParseException::class);
        (new Http2Reader())->feed((new Http2Frame(Http2Frame::HEADERS, $flags, 1, $block))->toBytes());
    }

    /**
     * @return array<string, array{array<int, array{string, string}>}>
     */
    public static function malformedFields(): array
    {
        $get = [[':method', 'GET'], [':scheme', 'https'], [':path', '/']];

        return [
            'injection in a value' => [[...$get, ['x', "a\r\nTransfer-Encoding: chunked"]]],
            'injection in the target' => [[[':method', 'GET'], [':scheme', 'https'], [':path', "/ HTTP/1.1\r\nX: 1"]]],
            'majuscule' => [[...$get, ['X-A', '1']]],
            'transfer-encoding' => [[...$get, ['transfer-encoding', 'chunked']]],
            'pseudo-header after a header' => [[['a', '1'], ...$get]],
            'repeated pseudo-header' => [[...$get, [':path', '/b']]],
            'pseudo-header manquant' => [[[':method', 'GET'], [':path', '/']]],
            'pseudo-header inconnu' => [[...$get, [':evil', '1']]],
            'contradictory hosts' => [[...$get, [':authority', 'a'], ['host', 'b']]],
            'longueur fausse' => [[...$get, ['content-length', '5']]],
            'espace final' => [[...$get, ['a', 'b ']]],
        ];
    }

    #[DataProvider('malformedFrames')]
    public function testRejectsMalformedFrames(Http2Frame ...$frames): void
    {
        $this->expectException(ParseException::class);
        (new Http2Reader(maxHeaderListSize: 1000))->feed(
            implode('', array_map(static fn(Http2Frame $f): string => $f->toBytes(), $frames)),
        );
    }

    /**
     * @return array<string, array<int, Http2Frame>>
     */
    public static function malformedFrames(): array
    {
        $open = new Http2Frame(Http2Frame::HEADERS, 0, 1, '');

        return [
            'trame trop longue' => [new Http2Frame(Http2Frame::DATA, 0, 1, str_repeat('a', 16385))],
            'DATA without a stream' => [new Http2Frame(Http2Frame::DATA, 0, 0, 'a')],
            'lone CONTINUATION' => [new Http2Frame(Http2Frame::CONTINUATION, 0, 1, '')],
            'bloc interrompu' => [$open, new Http2Frame(Http2Frame::DATA, 0, 1, 'a')],
            'remplissage trop long' => [new Http2Frame(Http2Frame::DATA, Http2Frame::PADDED, 1, "\x05a")],
            'padding without a length' => [new Http2Frame(Http2Frame::DATA, Http2Frame::PADDED, 1, '')],
            'endless CONTINUATION' => [$open, new Http2Frame(Http2Frame::CONTINUATION, 0, 1, str_repeat('a', 1001))],
            'PUSH_PROMISE trop courte' => [new Http2Frame(Http2Frame::PUSH_PROMISE, Http2Frame::END_HEADERS, 1, 'a')],
        ];
    }

    #[DataProvider('malformedHttp3')]
    public function testRejectsMalformedHttp3(string $hex): void
    {
        $this->expectException(ParseException::class);
        (new Http3Reader())->read(0, (string) hex2bin($hex));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function malformedHttp3(): array
    {
        return [
            'empty' => [''],
            'DATA before the headers' => ['000161'],
            'truncated frame' => ['0105d9'],
            'SETTINGS on a request stream' => ['0400'],
        ];
    }

    public function testOnlyHttpMessagesCanBeWritten(): void
    {
        $this->expectException(WriteException::class);
        (new Http2Writer())->write(UniversalMime::parse("Subject: a\r\n\r\n"), 1);
    }

    private function upload(): Message
    {
        return new Message(
            StartLine::request('POST', '/upload?x=1', 'HTTP', '1.1'),
            new HeaderBag([
                new Header('Host', 'example.com'),
                new Header('Connection', 'keep-alive, X-Hop'),
                new Header('X-Hop', '1'),
                new Header('Cookie', 'a=b'),
                new Header('Content-Type', 'multipart/form-data'),
                new Header('Content-Encoding', 'gzip'),
            ]),
            null,
            [Part::attachment(random_bytes(40000), 'é.bin'), Part::text('end')],
        );
    }

    private function assertUpload(Message $message, string $version): void
    {
        $this->assertSame("POST /upload?x=1 HTTP/{$version}", $message->startLine?->raw);
        $this->assertSame('https', $message->startLine->scheme);
        $this->assertSame('example.com', $message->headers->get('Host')?->value);
        $this->assertSame('a=b', $message->headers->get('Cookie')?->value);
        $this->assertFalse($message->headers->has('X-Hop'));
        $this->assertCount(2, $message->parts);
        $this->assertSame(40000, \strlen($message->parts[0]->body->contents()));
        $this->assertSame('é.bin', $message->parts[0]->headers->contentDisposition()?->filename());
        $this->assertSame('end', $message->parts[1]->body->contents());
    }
}
