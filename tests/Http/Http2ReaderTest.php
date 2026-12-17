<?php

declare(strict_types=1);

namespace UniversalMime\Tests\Http;

use PHPUnit\Framework\TestCase;
use UniversalMime\Exception\ParseException;
use UniversalMime\Http\Compression\HpackEncoder;
use UniversalMime\Http\Http2Frame;
use UniversalMime\Http\Http2Reader;
use UniversalMime\Model\Header;

/**
 * HTTP/2 framing details (RFC 9113 §4.1, §6.1, §6.2, §6.6) and the reader's configurable limits.
 */
final class Http2ReaderTest extends TestCase
{
    public function testStreamIdentifiersIgnoreTheReservedBitAndUseAllFourOctets(): void
    {
        $block = $this->block(':status', '200');
        $bytes = substr(pack('N', \strlen($block)), 1)
            . pack('CCN', Http2Frame::HEADERS, Http2Frame::END_HEADERS | Http2Frame::END_STREAM, 0x81020305) . $block;

        $received = (new Http2Reader())->feed($bytes);

        $this->assertSame(0x01020305, $received[0]->streamId);
    }

    public function testPromisedStreamIsReadFromTheFirstFourOctets(): void
    {
        $promise = pack('N', 0x80000102) . $this->block(':method', 'GET', ':scheme', 'https', ':path', '/style.css');
        $received = (new Http2Reader())->feed((new Http2Frame(Http2Frame::PUSH_PROMISE, Http2Frame::END_HEADERS, 1, $promise))->toBytes());

        $this->assertTrue($received[0]->isPromised);
        $this->assertSame(0x102, $received[0]->streamId);
        $this->assertSame('/style.css', $received[0]->message->startLine?->target);
    }

    public function testPaddingMayFillTheWholeFrame(): void
    {
        $reader = new Http2Reader();
        $reader->feed((new Http2Frame(Http2Frame::HEADERS, Http2Frame::END_HEADERS, 1, $this->block(':status', '200')))->toBytes());
        $reader->feed((new Http2Frame(Http2Frame::DATA, Http2Frame::PADDED, 1, "\x04" . 'pppp'))->toBytes());
        $received = $reader->feed((new Http2Frame(Http2Frame::DATA, Http2Frame::PADDED | Http2Frame::END_STREAM, 1, "\x02" . 'okpp'))->toBytes());

        $this->assertSame('ok', $received[0]->message->body?->contents());
    }

    public function testOpenStreamsAreLimitedButAnOpenStreamCanGoOn(): void
    {
        $reader = new Http2Reader(maxConcurrentStreams: 2);
        foreach ([1, 3] as $stream) {
            $reader->feed((new Http2Frame(Http2Frame::HEADERS, Http2Frame::END_HEADERS, $stream, $this->block(':status', '200')))->toBytes());
        }
        $trailers = $reader->feed((new Http2Frame(Http2Frame::HEADERS, Http2Frame::END_HEADERS | Http2Frame::END_STREAM, 3, $this->block('grpc-status', '0')))->toBytes());
        $this->assertSame('0', $trailers[0]->message->trailers?->get('grpc-status')?->value);

        $reader->feed((new Http2Frame(Http2Frame::HEADERS, Http2Frame::END_HEADERS, 5, $this->block(':status', '200')))->toBytes());
        $this->expectException(ParseException::class);
        $reader->feed((new Http2Frame(Http2Frame::HEADERS, Http2Frame::END_HEADERS, 7, $this->block(':status', '200')))->toBytes());
    }

    public function testIdleOnlyWithNothingPending(): void
    {
        $reader = new Http2Reader();
        $this->assertTrue($reader->isIdle());

        $open = (new Http2Frame(Http2Frame::HEADERS, Http2Frame::END_HEADERS, 1, $this->block(':status', '200')))->toBytes();
        $reader->feed($open);
        $this->assertFalse($reader->isIdle(), 'a stream is open');

        $end = (new Http2Frame(Http2Frame::DATA, Http2Frame::END_STREAM, 1, 'x'))->toBytes();
        $reader->feed(substr($end, 0, 5));
        $this->assertFalse($reader->isIdle(), 'part of a frame is waiting');
        $reader->feed(substr($end, 5));
        $this->assertTrue($reader->isIdle());

        $reader->feed((new Http2Frame(Http2Frame::HEADERS, 0, 3, $this->block(':status', '200')))->toBytes());
        $this->assertFalse($reader->isIdle(), 'a header block is not finished');
    }

    public function testSecondFrameIncompleteBehindACompleteOne(): void
    {
        $first = (new Http2Frame(Http2Frame::HEADERS, Http2Frame::END_HEADERS | Http2Frame::END_STREAM, 1, $this->block(':status', '204')))->toBytes();
        $second = (new Http2Frame(Http2Frame::HEADERS, Http2Frame::END_HEADERS | Http2Frame::END_STREAM, 3, $this->block(':status', '404', 'x', str_repeat('y', 40))))->toBytes();
        $reader = new Http2Reader();

        $this->assertCount(1, $reader->feed($first . substr($second, 0, -1)));
        $received = $reader->feed(substr($second, -1));
        $this->assertSame(404, $received[0]->message->startLine?->statusCode);
    }

    private function block(string ...$pairs): string
    {
        $fields = [];
        foreach (array_chunk($pairs, 2) as [$name, $value]) {
            $fields[] = new Header($name, $value);
        }

        return (new HpackEncoder())->encode($fields);
    }
}
