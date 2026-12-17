<?php

declare(strict_types=1);

namespace UniversalMime\Tests\Visitor;

use PHPUnit\Framework\TestCase;
use UniversalMime\Model\Header;
use UniversalMime\Model\HeaderBag;
use UniversalMime\Model\Message;
use UniversalMime\UniversalMime;
use UniversalMime\Visitor\DebugVisitor;
use UniversalMime\Visitor\DotGraphVisitor;
use UniversalMime\Visitor\JsonVisitor;
use UniversalMime\Visitor\MessageWalker;

/**
 * The exact output of each visitor for one message that goes through every node kind: start-line,
 * headers, text and binary parts, attached message, trailers, MSRP flag. Expected files in expected/.
 */
final class VisitorOutputTest extends TestCase
{
    public function testDebug(): void
    {
        $visitor = new DebugVisitor();
        (new MessageWalker())->walk(self::message(), $visitor);

        $this->assertStringEqualsFile(__DIR__ . '/expected/debug.txt', $visitor->toText());
    }

    public function testJson(): void
    {
        $visitor = new JsonVisitor(true);
        (new MessageWalker())->walk(self::message(), $visitor);

        $this->assertStringEqualsFile(__DIR__ . '/expected/message.json', $visitor->toJson() . "\n");
        $this->assertSame(
            json_encode($visitor->toArray(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            $visitor->toJson(JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        );
    }

    public function testJsonOfAResponseAndInvalidUtf8InAHeader(): void
    {
        $visitor = new JsonVisitor();
        (new MessageWalker())->walk(UniversalMime::parse("HTTP/1.1 404 Not Found\r\nX-Raw: \xFF\r\nContent-Length: 0\r\n\r\n"), $visitor);

        $this->assertSame(
            ['raw' => 'HTTP/1.1 404 Not Found', 'protocol' => 'HTTP', 'version' => '1.1', 'status_code' => 404, 'reason' => 'Not Found'],
            $visitor->toArray()['start_line'] ?? null,
        );
        $this->assertStringContainsString('"value": "\\ufffd"', $visitor->toJson(JSON_PRETTY_PRINT));
    }

    public function testDot(): void
    {
        $visitor = new DotGraphVisitor();
        (new MessageWalker())->walk(self::message(), $visitor);

        $this->assertStringEqualsFile(__DIR__ . '/expected/message.dot', $visitor->toDot());
    }

    public function testVisitorsRefuseToBeUsedWithoutTheWalker(): void
    {
        foreach ([new JsonVisitor(), new DotGraphVisitor()] as $visitor) {
            try {
                $visitor->visitHeader(new Header('Subject', 'shown by every visitor'));
                $this->fail($visitor::class . ' accepted a header outside any message.');
            } catch (\LogicException $exception) {
                $this->assertStringContainsString('MessageWalker', $exception->getMessage());
            }
        }
    }

    private static function message(): Message
    {
        $inner = "Subject: a \"quoted\" subject that goes on and on, far longer than any label should be shown\r\n\r\nhi";
        $parts = "--b\r\nContent-Type: text/plain\r\n\r\nhé \"quoted\"\r\n"
            . "--b\r\nContent-Type: application/octet-stream\r\n\r\n\xff\x00\r\n"
            . "--b\r\nContent-Type: message/rfc822\r\n\r\n{$inner}\r\n--b--\r\n";
        $read = UniversalMime::parse(
            "MESSAGE sip:bob@example.com SIP/2.0\r\nContent-Type: multipart/mixed; boundary=b\r\nContent-Length: "
            . \strlen($parts) . "\r\n\r\n{$parts}",
        );

        return new Message($read->startLine, $read->headers, $read->body, $read->parts, '$', new HeaderBag([new Header('X-Trailer', 'end')]));
    }
}
