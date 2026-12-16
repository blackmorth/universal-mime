<?php

declare(strict_types=1);

namespace UniversalMime\Tests\Parser;

use PHPUnit\Framework\TestCase;
use UniversalMime\Parser\ParserFactory;
use UniversalMime\Parser\Stream\ResourceStream;
use UniversalMime\UniversalMime;
use UniversalMime\Wire\Line;

final class MessageStreamParserTest extends TestCase
{
    public function testParsesSimpleHttpMessage(): void
    {
        $raw
            = "GET /index.html HTTP/1.1" . Line::CRLF
            . "Host: example.com" . Line::CRLF
            . "X-Test: ok" . Line::CRLF
            . Line::CRLF
            . "BODY";

        $handle = fopen('php://memory', 'r+');
        self::assertIsResource($handle);
        $stream = new ResourceStream($handle);
        $stream->write($raw);
        $stream->rewind();

        $parser = ParserFactory::message();
        $msg = $parser->parse($stream);

        $this->assertSame("request", $msg->startLine?->type);
        $this->assertSame("ok", $msg->headers->get("X-Test")?->value);
    }

    public function testParsesEmailMessageWithoutStartLine(): void
    {
        $raw
            = "Subject: Hello" . Line::CRLF
            . "From: alice@example.com" . Line::CRLF
            . Line::CRLF
            . "BODY";

        $handle = fopen('php://memory', 'r+');
        self::assertIsResource($handle);
        $stream = new ResourceStream($handle);
        $stream->write($raw);
        $stream->rewind();

        $parser = ParserFactory::message();
        $msg = $parser->parse($stream);

        $this->assertNull($msg->startLine);
        $this->assertSame("Hello", $msg->headers->get("Subject")?->value);
        $this->assertSame("alice@example.com", $msg->headers->get("From")?->value);
    }

    /**
     * Found by the fuzz: the lines were dropped, and the body written after an empty line was
     * read back as an RTSP response.
     */
    public function testLinesWithoutAValidHeaderStayInTheBody(): void
    {
        $raw = "garbled line\n\nRTSP/2.0 200 OK\r\n\r\n";

        $message = UniversalMime::parse($raw);
        $written = UniversalMime::write($message);

        $this->assertNull($message->startLine);
        $this->assertSame(0, \count($message->headers));
        $this->assertSame($raw, $message->body?->contents());
        $this->assertSame($written, UniversalMime::write(UniversalMime::parse($written)));
    }
}
