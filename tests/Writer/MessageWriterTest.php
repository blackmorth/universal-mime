<?php

declare(strict_types=1);

namespace UniversalMime\Tests\Writer;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UniversalMime\Exception\WriteException;
use UniversalMime\Model\Body;
use UniversalMime\Model\Header;
use UniversalMime\Model\HeaderBag;
use UniversalMime\Model\Message;
use UniversalMime\Model\Part;
use UniversalMime\Model\StartLine;
use UniversalMime\UniversalMime;

final class MessageWriterTest extends TestCase
{
    public function testEmailWithAlternativeAndAttachment(): void
    {
        $subject = 'Réunion décalée : ' . str_repeat('ordre du jour très long ', 8) . 'fin';
        $written = UniversalMime::write(Message::withContent(
            null,
            new HeaderBag([new Header('From', 'Élodie <e@example.com>'), new Header('Subject', $subject)]),
            Part::multipart(
                'mixed',
                Part::multipart('alternative', Part::text("Été\nfin "), Part::text('<p>Été</p>', 'html')),
                Part::attachment("\0\xFF\r\n", 'résumé "1".pdf', 'application/pdf'),
            ),
        ));

        $this->assertDoesNotMatchRegularExpression('/[^\x20-\x7E\r\n]|(?<!\r)\n|[^\r\n]{79}/', $written);
        $this->assertStringContainsString("\r\nMIME-Version: 1.0\r\n", $written);

        $message = UniversalMime::parse($written);
        $this->assertSame('Élodie <e@example.com>', $message->headers->get('From')?->value);
        $this->assertSame($subject, $message->headers->get('Subject')?->value);
        $this->assertSame("Été\r\nfin ", $message->parts[0]->children[0]->body->contents());
        $this->assertSame('<p>Été</p>', $message->parts[0]->children[1]->body->contents());
        $this->assertSame("\0\xFF\r\n", $message->parts[1]->body->contents());
        $this->assertSame('résumé "1".pdf', $message->parts[1]->headers->contentDisposition()?->filename());

        $this->assertSame($written, UniversalMime::write($message), 'Reading then rewriting changes nothing.');
    }

    public function testSipMessageAlwaysHasContentLength(): void
    {
        $message = new Message(
            StartLine::request('OPTIONS', 'sip:bob@example.com', 'SIP', '2.0'),
            new HeaderBag([new Header('Subject', 'é')]),
        );

        $this->assertSame(
            "OPTIONS sip:bob@example.com SIP/2.0\r\nSubject: é\r\nContent-Length: 0\r\n\r\n",
            UniversalMime::write($message),
        );
    }

    public function testContentLengthIsRecomputed(): void
    {
        $message = new Message(
            StartLine::response('HTTP', '1.1', 200, 'OK'),
            new HeaderBag([new Header('Content-Length', '99'), new Header('Content-Length', '98')]),
            Body::fromString('hello'),
        );

        $this->assertSame("HTTP/1.1 200 OK\r\nContent-Length: 5\r\n\r\nhello", UniversalMime::write($message));
    }

    public function testNotModifiedKeepsItsContentLength(): void
    {
        $raw = "HTTP/1.1 304 Not Modified\r\nContent-Length: 1234\r\n\r\n";

        $this->assertSame($raw, UniversalMime::write(UniversalMime::parse($raw)));
    }

    /** RFC 9110 §8.6: 1xx, 204 and 304 never have a body, so their Content-Length is kept as is. */
    #[DataProvider('statusesAndLengths')]
    public function testContentLengthOfAnEmptyResponse(int $status, string $length): void
    {
        $message = new Message(
            StartLine::response('HTTP', '1.1', $status, 'Reason'),
            new HeaderBag([new Header('Content-Length', '1234')]),
            Body::fromString(''),
        );

        $this->assertSame("HTTP/1.1 {$status} Reason\r\nContent-Length: {$length}\r\n\r\n", UniversalMime::write($message));
    }

    /** @return iterable<string, array{int, string}> */
    public static function statusesAndLengths(): iterable
    {
        yield '100' => [100, '1234'];
        yield '199' => [199, '1234'];
        yield '200' => [200, '0'];
        yield '203' => [203, '0'];
        yield '204' => [204, '1234'];
        yield '205' => [205, '0'];
        yield '303' => [303, '0'];
        yield '304' => [304, '1234'];
        yield '305' => [305, '0'];
    }

    #[DataProvider('encodingHeaders')]
    public function testEncodingsAreReapplied(string $headers, string $body): void
    {
        // Without an announced length, a request has no body (RFC 9112 §6.3).
        $length = str_contains($headers, 'Transfer-Encoding') ? '' : "\r\nContent-Length: " . \strlen($body);
        $raw = "POST / HTTP/1.1\r\n{$headers}{$length}\r\n\r\n{$body}";
        $message = UniversalMime::parse($raw);
        $again = UniversalMime::parse(UniversalMime::write($message));

        $this->assertNotSame('', $message->body?->contents());
        $this->assertSame($message->body?->contents(), $again->body?->contents());
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function encodingHeaders(): array
    {
        $gzip = (string) gzencode('data');
        $chunked = dechex(\strlen($gzip)) . "\r\n{$gzip}\r\n0\r\n\r\n";

        return [
            'gzip' => ['Content-Encoding: gzip', $gzip],
            'gzip puis chunked' => ['Transfer-Encoding: gzip, chunked', $chunked],
            'unknown encoding' => ['Content-Encoding: gzip, br', 'opaque'],
        ];
    }

    public function testBoundaryFoundInAPartIsReplaced(): void
    {
        $message = new Message(
            null,
            new HeaderBag([new Header('Content-Type', 'multipart/mixed; boundary=b; x=1')]),
            null,
            [new Part(new HeaderBag([]), Body::fromString("a\r\n--b\r\nc")), new Part(new HeaderBag([]), Body::fromString(''))],
        );
        $read = UniversalMime::parse(UniversalMime::write($message));

        $this->assertCount(2, $read->parts);
        $this->assertSame("a\r\n--b\r\nc", $read->parts[0]->body->contents());
        $this->assertSame('', $read->parts[1]->body->contents());
        $this->assertSame('1', $read->headers->contentType()?->getParam('x')?->value);
    }

    public function testFormDataFilenameStaysPlain(): void
    {
        $disposition = 'form-data; name="f"; filename="é.txt"';
        $written = UniversalMime::write(new Message(
            StartLine::request('POST', '/', 'HTTP', '1.1'),
            new HeaderBag([new Header('Content-Type', 'multipart/form-data')]),
            null,
            [new Part(new HeaderBag([new Header('Content-Disposition', $disposition)]), Body::fromString('x'))],
        ));

        $this->assertStringContainsString("Content-Disposition: {$disposition}\r\n", $written);
    }

    #[DataProvider('unsafeMessages')]
    public function testRefusesInjection(Message $message): void
    {
        $this->expectException(WriteException::class);
        UniversalMime::write($message);
    }

    /**
     * @return array<string, array{Message}>
     */
    public static function unsafeMessages(): array
    {
        return [
            'valeur' => [new Message(null, new HeaderBag([new Header('Subject', "a\r\nBcc: x@y")]))],
            'content-type' => [new Message(null, new HeaderBag([new Header('Content-Type', "text/é\nX: 1")]))],
            'nom' => [new Message(null, new HeaderBag([new Header("X\r\nY", 'a')]))],
            'start-line' => [new Message(new StartLine("GET / HTTP/1.1\r\nX: 1", 'request', 'HTTP'), new HeaderBag([]))],
        ];
    }
}
