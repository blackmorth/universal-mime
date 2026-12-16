<?php

declare(strict_types=1);

namespace UniversalMime\Tests\Rtsp;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UniversalMime\Exception\ParseException;
use UniversalMime\Model\Message;
use UniversalMime\Parser\Stream\MemoryStream;
use UniversalMime\Rtsp\InterleavedFrame;
use UniversalMime\Rtsp\RtspConnectionReader;

/**
 * RTSP connection carrying interleaved binary data (RFC 7826 §14).
 */
final class RtspConnectionReaderTest extends TestCase
{
    public function testMessagesAndFramesComeBackInOrder(): void
    {
        $rtp = "\x80\x60\x00\x01" . str_repeat("\x24", 8);
        $reader = new RtspConnectionReader(new MemoryStream(
            "RTSP/2.0 200 OK\r\nCSeq: 3\r\nContent-Length: 2\r\n\r\nok"
            . (new InterleavedFrame(0, $rtp))->toBytes()
            . (new InterleavedFrame(1, ''))->toBytes()
            . "\$\x02\x01\x2C" . str_repeat('r', 300)
            . "PLAY_NOTIFY rtsp://example.com/s RTSP/2.0\r\nCSeq: 4\r\n\r\n",
        ));

        $response = $reader->next();
        $this->assertInstanceOf(Message::class, $response);
        $this->assertSame('ok', $response->body?->contents());
        $this->assertEquals(new InterleavedFrame(0, $rtp), $reader->next());
        $this->assertEquals(new InterleavedFrame(1, ''), $reader->next());
        $this->assertEquals(new InterleavedFrame(2, str_repeat('r', 300)), $reader->next());
        $this->assertSame('PLAY_NOTIFY', $this->message($reader->next())->startLine?->method);
        $this->assertNull($reader->next());
    }

    public function testFrameBytes(): void
    {
        $this->assertSame("\$\x07\x00\x03abc", (new InterleavedFrame(7, 'abc'))->toBytes());
        $this->assertSame("\$\xFF\xFF\xFF", substr((new InterleavedFrame(255, str_repeat('x', 0xFFFF)))->toBytes(), 0, 4));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function truncated(): iterable
    {
        yield 'header' => ["\$\x00\x00"];
        yield 'payload' => ["\$\x00\x00\x05abc"];
    }

    #[DataProvider('truncated')]
    public function testTruncatedFrameIsAnError(string $bytes): void
    {
        $this->expectException(ParseException::class);

        (new RtspConnectionReader(new MemoryStream($bytes)))->next();
    }

    /**
     * @return iterable<string, array{int, int}>
     */
    public static function outOfRange(): iterable
    {
        yield 'negative channel' => [-1, 0];
        yield 'channel above one octet' => [256, 0];
        yield 'payload above two octets' => [0, 0x10000];
    }

    #[DataProvider('outOfRange')]
    public function testFrameLimits(int $channel, int $length): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new InterleavedFrame($channel, str_repeat('x', $length));
    }

    private function message(Message|InterleavedFrame|null $next): Message
    {
        $this->assertInstanceOf(Message::class, $next);

        return $next;
    }
}
