<?php

declare(strict_types=1);

namespace UniversalMime\Tests\Parser;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UniversalMime\Exception\ParseException;
use UniversalMime\UniversalMime;

final class MessageFormatsTest extends TestCase
{
    public function testEmailWithUnixLineEndings(): void
    {
        $message = UniversalMime::parse("Subject: Hello\nX_Odd.Name: 1\n\nline 1\nline 2\n");

        $this->assertSame('Hello', $message->headers->get('Subject')?->value);
        $this->assertSame('1', $message->headers->get('X_Odd.Name')?->value);
        $this->assertSame("line 1\nline 2\n", $message->body?->contents());
    }

    public function testEmailWithoutHeaders(): void
    {
        $message = UniversalMime::parse("\r\nNot: a header\r\n");

        $this->assertCount(0, $message->headers);
        $this->assertSame("Not: a header\r\n", $message->body?->contents());
    }

    public function testNestedMultipart(): void
    {
        $message = UniversalMime::parse(implode("\r\n", [
            'Content-Type: multipart/mixed; boundary="outer"',
            '',
            'preamble',
            '--outer',
            'Content-Type: multipart/alternative; boundary=outer-inner',
            '',
            '--outer-inner',
            '',
            'text',
            '--outer-inner',
            'Content-Type: text/html',
            '',
            '<p>html</p>',
            '--outer-inner--',
            '--outer',
            'Content-Transfer-Encoding: base64',
            '',
            'AAEC',
            '--outer--',
            'epilogue',
        ]));

        $this->assertNull($message->body);
        $this->assertCount(2, $message->parts);
        $this->assertCount(2, $message->parts[0]->children);
        $this->assertSame('text', $message->parts[0]->children[0]->body->contents());
        $this->assertSame('<p>html</p>', $message->parts[0]->children[1]->body->contents());
        $this->assertSame("\0\1\2", $message->parts[1]->body->contents());
    }

    public function testMultipartWithoutBoundaryIsAPlainBody(): void
    {
        $message = UniversalMime::parse("Content-Type: multipart/mixed\r\n\r\n--b\r\n");

        $this->assertSame([], $message->parts);
        $this->assertSame("--b\r\n", $message->body?->contents());
    }

    public function testPartCutInsideItsHeadersDoesNotSwallowTheNext(): void
    {
        $message = UniversalMime::parse(
            "Content-Type: multipart/mixed; boundary=b\r\n\r\n--b\r\nX-A: 1\r\n--b\r\n\r\nsecond\r\n--b--",
        );

        $this->assertCount(2, $message->parts);
        $this->assertSame('second', $message->parts[1]->body->contents());
    }

    public function testTruncatedMultipartKeepsItsLastBytes(): void
    {
        $message = UniversalMime::parse("Content-Type: multipart/mixed; boundary=b\r\n\r\n--b\r\n\r\ncut\r\n");

        $this->assertSame("cut\r\n", $message->parts[0]->body->contents());
    }

    public function testTransferEncodingIsRemovedBeforeContentEncoding(): void
    {
        $message = UniversalMime::parse(
            "Content-Encoding: gzip\r\nContent-Transfer-Encoding: base64\r\n\r\n" . base64_encode((string) gzencode('data')),
        );

        $this->assertSame('data', $message->body?->contents());
    }

    public function testUnknownContentEncodingLeavesBodyUntouched(): void
    {
        $message = UniversalMime::parse("HTTP/1.1 200 OK\r\nContent-Encoding: gzip, br\r\nContent-Length: 3\r\n\r\nxyz");

        $this->assertSame('xyz', $message->body?->contents());
    }

    public function testSipCompactForms(): void
    {
        $message = UniversalMime::parse(
            "\r\nINVITE sip:bob@example.com SIP/2.0\r\nc: multipart/mixed;boundary=b\r\nl: 22\r\n\r\n--b\r\n\r\nv=0\r\n--b--\r\n  IGNORED",
        );

        $this->assertSame('INVITE', $message->startLine?->method);
        $this->assertSame('SIP', $message->startLine->protocol);
        $this->assertSame('v=0', $message->parts[0]->body->contents());
    }

    public function testResponseDetails(): void
    {
        $startLine = UniversalMime::parse("SIP/2.0 486 Busy Here\r\n\r\n")->startLine;

        $this->assertSame(486, $startLine?->statusCode);
        $this->assertSame('Busy Here', $startLine->reasonPhrase);
    }

    #[DataProvider('invalidLengths')]
    public function testRejectsAmbiguousContentLength(string $headers): void
    {
        $this->expectException(ParseException::class);
        UniversalMime::parse("POST / HTTP/1.1\r\n{$headers}\r\n\r\nabcdef");
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidLengths(): array
    {
        return [
            'contradictoires' => ["Content-Length: 3\r\nContent-Length: 4"],
            'liste contradictoire' => ['Content-Length: 3, 4'],
            'negative' => ['Content-Length: -1'],
            'texte' => ['Content-Length: abc'],
        ];
    }

    public function testRepeatedIdenticalContentLengthIsAccepted(): void
    {
        $message = UniversalMime::parse("POST / HTTP/1.1\r\nContent-Length: 3, 3\r\n\r\nabcdef");

        $this->assertSame('abc', $message->body?->contents());
        $this->assertSame('abc', $message->body->contents());
    }

    public function testVeryDeepNestingIsBounded(): void
    {
        $body = 'x';
        for ($i = 0; $i < 200; $i++) {
            $body = "--b{$i}\r\nContent-Type: multipart/mixed; boundary=b" . ($i - 1) . "\r\n\r\n{$body}\r\n--b{$i}--";
        }
        $parts = UniversalMime::parse("Content-Type: multipart/mixed; boundary=b199\r\n\r\n{$body}")->parts;

        $depth = 0;
        while ($parts !== []) {
            $depth++;
            $parts = $parts[0]->children;
        }
        $this->assertSame(32, $depth);
    }
}
