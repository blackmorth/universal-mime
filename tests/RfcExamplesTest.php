<?php

declare(strict_types=1);

namespace UniversalMime\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UniversalMime\Model\ContentDisposition;
use UniversalMime\Model\ContentType;
use UniversalMime\Email\Address;
use UniversalMime\Email\AddressGroup;
use UniversalMime\Email\AddressList;
use UniversalMime\Email\Email;
use UniversalMime\Exception\ParseException;
use UniversalMime\Model\Header;
use UniversalMime\Model\Message;
use UniversalMime\Model\Part;
use UniversalMime\Parser\Stream\MemoryStream;
use UniversalMime\UniversalMime;
use UniversalMime\Wire\Header\EncodedWordDecoder;

/**
 * Cases taken from the RFC examples: when in doubt, the RFC text decides.
 * Coverage table: docs/rfc.md
 */
final class RfcExamplesTest extends TestCase
{
    /** RFC 2045 §6.7 */
    public function testQuotedPrintableSoftBreaks(): void
    {
        $message = UniversalMime::parse(
            "Content-Transfer-Encoding: quoted-printable\r\n\r\n"
            . "Now's the time =\r\nfor all folk to come=\r\n to the aid of their country.",
        );

        $this->assertSame("Now's the time for all folk to come to the aid of their country.", $message->body?->contents());
    }

    /** RFC 2046 §5.1.1 */
    public function testMultipartWithImplicitAndExplicitTypes(): void
    {
        $message = UniversalMime::parse(implode("\r\n", [
            'From: Nathaniel Borenstein <nsb@bellcore.com>',
            'Subject: Sample message',
            'MIME-Version: 1.0',
            'Content-type: multipart/mixed; boundary="simple boundary"',
            '',
            'This is the preamble.  It is to be ignored.',
            '',
            '--simple boundary',
            '',
            'This is implicitly typed plain US-ASCII text.',
            'It does NOT end with a linebreak.',
            '--simple boundary',
            'Content-type: text/plain; charset=us-ascii',
            '',
            'This is explicitly typed plain US-ASCII text.',
            'It DOES end with a linebreak.',
            '',
            '--simple boundary--',
            '',
            'This is the epilogue.  It is also to be ignored.',
        ]));

        $this->assertCount(2, $message->parts);
        $this->assertSame('text/plain', $message->parts[0]->contentType()->mime());
        $this->assertStringEndsWith('NOT end with a linebreak.', $message->parts[0]->body->contents());
        $this->assertStringEndsWith("DOES end with a linebreak.\r\n", $message->parts[1]->body->contents());
    }

    /** RFC 2049, annexe A */
    public function testComplexMultipart(): void
    {
        $message = UniversalMime::parse(implode("\r\n", [
            'MIME-Version: 1.0',
            'Subject: A multipart example',
            'Content-Type: multipart/mixed;',
            '              boundary=unique-boundary-1',
            '',
            '--unique-boundary-1',
            '',
            '  ... Some text appears here ...',
            '--unique-boundary-1',
            'Content-type: text/plain; charset=US-ASCII',
            '',
            'This could have been part of the previous part',
            '--unique-boundary-1',
            'Content-Type: multipart/parallel; boundary=unique-boundary-2',
            '',
            '--unique-boundary-2',
            'Content-Type: audio/basic',
            'Content-Transfer-Encoding: base64',
            '',
            'AAEC',
            '--unique-boundary-2',
            'Content-Type: image/jpeg',
            'Content-Transfer-Encoding: base64',
            '',
            '/9j/',
            '--unique-boundary-2--',
            '',
            '--unique-boundary-1',
            'Content-Type: message/rfc822',
            '',
            'From: (mailbox in US-ASCII)',
            'Subject: (subject in US-ASCII)',
            'Content-Type: Text/plain; charset=ISO-8859-1',
            'Content-Transfer-Encoding: Quoted-printable',
            '',
            'caf=E9',
            '--unique-boundary-1--',
        ]));
        $forwarded = UniversalMime::open($message->parts[3]);

        $this->assertCount(4, $message->parts);
        $this->assertSame("\xFF\xD8\xFF", $message->parts[2]->children[1]->body->contents());
        $this->assertInstanceOf(Message::class, $forwarded);
        $this->assertSame('café', $forwarded->textContents());
    }

    /** RFC 2047 §2 and §8 */
    #[DataProvider('encodedWords')]
    public function testEncodedWords(string $encoded, string $displayed): void
    {
        $this->assertSame($displayed, EncodedWordDecoder::decode($encoded));
    }

    /**
     * @return array<int, array{string, string}>
     */
    public static function encodedWords(): array
    {
        return [
            ['(=?ISO-8859-1?Q?a?=)', '(a)'],
            ['(=?ISO-8859-1?Q?a?= b)', '(a b)'],
            ['(=?ISO-8859-1?Q?a?= =?ISO-8859-1?Q?b?=)', '(ab)'],
            ['(=?ISO-8859-1?Q?a?=  =?ISO-8859-1?Q?b?=)', '(ab)'],
            ['(=?ISO-8859-1?Q?a_b?=)', '(a b)'],
            ['(=?ISO-8859-1?Q?a?= =?ISO-8859-2?Q?_b?=)', '(a b)'],
            ['=?ISO-8859-1?Q?Patrik_F=E4ltstr=F6m?= <paf@nada.kth.se>', 'Patrik Fältström <paf@nada.kth.se>'],
            [
                '=?ISO-8859-1?B?SWYgeW91IGNhbiByZWFkIHRoaXMgeW8=?= =?ISO-8859-2?B?dSB1bmRlcnN0YW5kIHRoZSBleGFtcGxlLg==?=',
                'If you can read this you understand the example.',
            ],
        ];
    }

    /** RFC 2231 §4.1 */
    public function testParameterContinuations(): void
    {
        $type = ContentType::fromHeaderValue(
            "application/x-stuff; title*0*=us-ascii'en'This%20is%20even%20more%20;"
            . ' title*1*=%2A%2A%2Afun%2A%2A%2A%20; title*2="isn\'t it!"',
        );

        $this->assertSame("This is even more ***fun*** isn't it!", $type->getParam('title')?->value);
        $this->assertSame('en', $type->getParam('title')->language);
    }

    /** RFC 6266 §5 */
    public function testExtendedFilenameIsPreferred(): void
    {
        $disposition = ContentDisposition::fromHeaderValue(
            'attachment; filename="EURO rates"; filename*=utf-8\'\'%e2%82%ac%20rates',
        );

        $this->assertSame('€ rates', $disposition->filename());
    }

    /**
     * RFC 4475: the RFC's SIP messages, octet for octet (tests/fixtures/rfc4475, taken from its appendix A).
     *
     * @return iterable<string, array{string}>
     */
    public static function sipTortureMessages(): iterable
    {
        // §3.1.1: valid messages, to read and rewrite without loss.
        foreach ([
            'wsinv', 'intmeth', 'esc01', 'escnull', 'esc02', 'lwsdisp', 'longreq', 'dblreq', 'semiuri',
            'transports', 'mpart01', 'unreason', 'noreason',
        ] as $name) {
            yield $name => [$name];
        }
    }

    #[DataProvider('sipTortureMessages')]
    public function testSipTortureMessagesSurviveRewriting(string $name): void
    {
        $message = UniversalMime::parse($this->sipFixture($name));
        $rewritten = UniversalMime::parse(UniversalMime::write($message));

        $this->assertSame('SIP', $message->startLine?->protocol);
        $this->assertSame($message->startLine->raw, $rewritten->startLine?->raw);
        $this->assertEquals($message->headers->without('Content-Length'), $rewritten->headers->without('Content-Length'));
        $this->assertSame($message->body?->contents(), $rewritten->body?->contents());
        $this->assertCount(\count($message->parts), $rewritten->parts);
    }

    /** RFC 4475 §3.1.1.1 */
    public function testSipShortTortuousInvite(): void
    {
        $headers = UniversalMime::parse($this->sipFixture('wsinv'))->headers;

        $this->assertSame('', $headers->get('Subject')?->value);              // "s:" compact and empty
        $this->assertCount(2, $headers->all('Via'));                          // "v:" and "Via" mixed
        $this->assertSame('newfangled value continued newfangled value', $headers->get('NewFangledHeader')?->value);
        $this->assertSame(';;,,;;,;', $headers->get('UnknownHeaderWithUnusualValue')?->value);
        $this->assertSame('0068', $headers->get('Max-Forwards')?->value);
    }

    /** RFC 4475 §3.1.1.8: a second message in the same datagram is ignored. */
    public function testSipExtraOctetsAfterContentLength(): void
    {
        $this->assertSame('', UniversalMime::parse($this->sipFixture('dblreq'))->body?->contents());
    }

    /** RFC 4475 §3.1.2.3 and §3.3.9: negative length, or several different lengths. */
    public function testSipInvalidContentLengthIsRefused(): void
    {
        foreach (['ncl', 'mcl01'] as $name) {
            try {
                UniversalMime::parse($this->sipFixture($name));
                $this->fail("{$name} should have been rejected.");
            } catch (ParseException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    /**
     * The example messages of an RFC, stored in tests/fixtures/<folder>.
     *
     * @return iterable<string, array{string}>
     */
    private static function fixtureFiles(string $directory, string $extension): iterable
    {
        foreach (glob(__DIR__ . "/fixtures/{$directory}/*.{$extension}") ?: [] as $path) {
            yield basename($path) => [$path];
        }
    }

    private function sipFixture(string $name): string
    {
        return (string) file_get_contents(__DIR__ . "/fixtures/rfc4475/{$name}.dat");
    }

    /**
     * RFC 3261 §24: the registration and session setup flows (tests/fixtures/rfc3261).
     * The SDP bodies are not reproduced there ("SDP not shown"): only the headers are replayed.
     *
     * @return iterable<string, array{string}>
     */
    public static function sipCallFlows(): iterable
    {
        yield from self::fixtureFiles('rfc3261', 'msg');
    }

    #[DataProvider('sipCallFlows')]
    public function testSipCallFlowHeadersSurviveRewriting(string $path): void
    {
        $raw = (string) file_get_contents($path);
        $message = UniversalMime::parse($raw);
        $rewritten = UniversalMime::parse(UniversalMime::write($message));

        $this->assertSame('SIP', $message->startLine?->protocol);
        $this->assertSame(strtok($raw, "\r"), $message->startLine->raw);
        $this->assertCount(substr_count($raw, "\nVia: "), $message->headers->all('Via'));
        $this->assertStringContainsString(str_starts_with(basename($path), '24.1') ? '843817637684230' : 'a84b4c76e66710', (string) $message->headers->get('Call-ID')?->value);
        $this->assertEquals($message->headers->without('Content-Length'), $rewritten->headers->without('Content-Length'));
    }

    /** RFC 3261 §24.2 F4: the folded line ";received=" belongs to the Via before it. */
    public function testSipCallFlowFoldedVia(): void
    {
        $vias = UniversalMime::parse((string) file_get_contents(__DIR__ . '/fixtures/rfc3261/24.2-f4.msg'))->headers->all('Via');

        $this->assertMatchesRegularExpression('/branch=z9hG4bK77ef4c2312983\.1\s*;received=192\.0\.2\.2$/', $vias[0]->value);
    }

    /**
     * RFC 7826, appendix A: the RTSP 2.0 (and HTTP) exchanges of the seven scenarios (tests/fixtures/rfc7826).
     * Two editorial fixes: in A.1, a stray empty line in the middle of the headers of the
     * response to the second SETUP is removed; the "Establish TCP/TLS connection" step of A.3,
     * which is not a message, is omitted. The Content-Length of the appendix's SDP bodies is
     * approximate (a few octets off), hence no exact length check.
     *
     * @return iterable<string, array{string}>
     */
    public static function rtspExamples(): iterable
    {
        yield from self::fixtureFiles('rfc7826', 'msg');
    }

    #[DataProvider('rtspExamples')]
    public function testRtspExamplesSurviveRewriting(string $path): void
    {
        $raw = (string) file_get_contents($path);
        $message = UniversalMime::parse($raw);
        $rewritten = UniversalMime::parse(UniversalMime::write($message));

        $this->assertSame(strtok($raw, "\r"), $message->startLine?->raw);
        $this->assertEquals($message->headers->without('Content-Length'), $rewritten->headers->without('Content-Length'));
        if ($message->startLine->protocol === 'RTSP') {
            $this->assertNotNull($message->headers->get('CSeq'));
        }
        if ($message->headers->get('Content-Length') !== null) {
            $this->assertStringStartsWith('v=0', (string) $message->body?->contents());
        }
    }

    /** RFC 7826 §18.54: a Transport folded over three lines stays a single header. */
    public function testRtspFoldedTransport(): void
    {
        $message = UniversalMime::parse((string) file_get_contents(__DIR__ . '/fixtures/rfc7826/1-06.msg'));

        $this->assertMatchesRegularExpression('/ssrc=A813FC13;\s+dest_addr="192\.0\.2\.53:8002".*src_addr=/', (string) $message->headers->get('Transport')?->value);
        $this->assertSame('OccldOFFq23KwjYpAnBbUr', $message->headers->get('Session')?->value);
    }

    /**
     * RFC 5322, appendix A: the 14 example messages (tests/fixtures/rfc5322, in appendix order).
     *
     * @return iterable<string, array{string}>
     */
    public static function emailExamples(): iterable
    {
        yield from self::fixtureFiles('rfc5322', 'eml');
    }

    #[DataProvider('emailExamples')]
    public function testEmailExampleAddressesAreReadable(string $path): void
    {
        $message = UniversalMime::parse((string) file_get_contents($path));

        $this->assertNull($message->startLine);
        foreach ($message->headers as $header) {
            if (Header::holdsAddresses($header->name)) {
                $list = AddressList::parse($header->value);
                $this->assertEquals($list, AddressList::parse($list->toHeaderValue()), $header->name);
            }
        }
    }

    /** RFC 5322 §A.1.2 and §A.1.3 */
    public function testEmailExampleGroupsAndQuotedNames(): void
    {
        $cc = AddressList::parse($this->emailExampleHeader('a03', 'Cc'));
        $this->assertSame('Giant; "Big" Box', $cc->addresses()[1]->name);

        $to = AddressList::parse($this->emailExampleHeader('a04', 'To'));
        $this->assertInstanceOf(AddressGroup::class, $to->entries[0]);
        $this->assertSame('A Group', $to->entries[0]->name);
        $this->assertCount(3, $to->addresses());
        $this->assertSame([], AddressList::parse($this->emailExampleHeader('a04', 'Cc'))->addresses());
    }

    /** RFC 5322 §A.2: the reply to the reply carries the whole chain. */
    public function testEmailExampleThread(): void
    {
        $reply = UniversalMime::parse((string) file_get_contents(__DIR__ . '/fixtures/rfc5322/a06.eml'));
        $headers = (new Email())->from('jdoe@machine.example')->to('smith@home.example')
            ->answering($reply)->toMessage()->headers;

        $this->assertSame('<3456@example.net>', $headers->get('In-Reply-To')?->value);
        $this->assertSame($this->emailExampleHeader('a07', 'References'), $headers->get('References')?->value);
    }

    /** RFC 5322 §A.5 and §A.6.3: comments, spaces and an empty folding line. */
    public function testEmailExampleOddities(): void
    {
        $to = AddressList::parse($this->emailExampleHeader('a11', 'To'))->addresses();
        $this->assertSame(['c@public.example', 'joe@example.org', 'jdoe@one.test'], array_map(
            static fn(Address $address): string => $address->email,
            $to,
        ));

        $this->assertSame('jdoe@machine.example', Address::parse($this->emailExampleHeader('a14', 'From'))->email);
        $this->assertSame('mary@example.net', Address::parse($this->emailExampleHeader('a14', 'To'))->email);
    }

    private function emailExampleHeader(string $name, string $header): string
    {
        $message = UniversalMime::parse((string) file_get_contents(__DIR__ . "/fixtures/rfc5322/{$name}.eml"));

        return $message->headers->get($header)->value ?? '';
    }

    /** RFC 2183 §3 */
    public function testDispositionWithModificationDate(): void
    {
        $part = UniversalMime::parse(
            "Content-Type: image/jpeg\r\n"
            . "Content-Disposition: attachment; filename=genome.jpeg;\r\n"
            . "  modification-date=\"Wed, 12 Feb 1997 16:29:51 -0500\";\r\n"
            . "Content-Description: a complete map of the human genome\r\n\r\n<jpeg data>",
        );
        $disposition = $part->headers->contentDisposition();

        $this->assertSame('attachment', $disposition?->type());
        $this->assertSame('genome.jpeg', $disposition->filename());
        $this->assertSame('Wed, 12 Feb 1997 16:29:51 -0500', $disposition->getParam('modification-date')?->value);
    }

    /** RFC 2387 §5.1, whose parameters are not separated by ";". */
    public function testRelatedWithParametersMissingSemicolons(): void
    {
        $message = UniversalMime::parse($this->fixture('rfc2387-5.1.eml'));
        $type = $message->contentType();

        $this->assertSame('<950120.aaCC@XIson.com>', $type->getParam('start')?->value);
        $this->assertSame('Application/X-FixedRecord', $type->getParam('type')?->value);
        $this->assertSame('-o ps', $type->getParam('start-info')?->value);
        $this->assertCount(2, $message->parts);
        $this->assertStringStartsWith("Old MacDonald had a farm\nE I E I O\n", $message->parts[1]->body->contents());
    }

    /** RFC 3464, appendix E: non-delivery report for several recipients. */
    public function testDeliveryStatusNotification(): void
    {
        $message = UniversalMime::parse($this->fixture('rfc3464-e2.eml'));
        $status = UniversalMime::open($message->parts[1]);

        $this->assertSame('delivery-status', $message->contentType()->getParam('report-type')?->value);
        $this->assertInstanceOf(Message::class, $status);
        $this->assertSame('dns; cs.utk.edu', $status->headers->get('Reporting-MTA')?->value);
        $this->assertSame(['failed', 'delayed', 'failed'], array_map(
            static fn(Part $recipient): ?string => $recipient->headers->get('Action')?->value,
            $status->parts,
        ));
        $this->assertSame(
            "smtp;  550 'arathib@vnet.IBM.COM' is not a registered gateway user",
            $status->parts[0]->headers->get('Diagnostic-Code')?->value,
        );
    }

    /** RFC 8098 §9: read receipt. */
    public function testDispositionNotification(): void
    {
        $message = UniversalMime::parse($this->fixture('rfc8098-9.eml'));
        $notification = UniversalMime::open($message->parts[1]);

        $this->assertInstanceOf(Message::class, $notification);
        $this->assertSame('<199509192301.23456@example.org>', $notification->headers->get('Original-Message-ID')?->value);
        $this->assertSame('manual-action/MDN-sent-manually; displayed', $notification->headers->get('Disposition')?->value);
    }

    /**
     * RFC 3420 §3.1: valid fragments, with or without a start-line, with or without a body.
     *
     * @return iterable<string, array{string, ?string, int}>
     */
    public static function sipFragments(): iterable
    {
        yield 'start-line only' => ['INVITE sip:alice@atlanta.com SIP/2.0', 'INVITE', 0];
        yield 'response only' => ['SIP/2.0 603 Declined', null, 0];
        yield 'folded headers' => [
            "REGISTER sip:atlanta.com SIP/2.0\r\nTo: sip:alice@atlanta.com\r\n"
            . "Contact: <sip:alicepc@atlanta.com>;q=0.9,\r\n         <sip:alicemobile@atlanta.com>;q=0.1",
            'REGISTER',
            2,
        ];
        yield 'without start-line' => [
            "From: Alice <sip:alice@atlanta.com>\r\nTo: Bob <sip:bob@biloxi.com>\r\nCall-ID: a84b4c76e66710\r\nCseq: 314159 INVITE",
            null,
            4,
        ];
        yield 'with body' => ["Content-Type: text/plain\r\nContent-Length: 11\r\n\r\nHi There!\r\n", null, 2];
    }

    #[DataProvider('sipFragments')]
    public function testSipFragments(string $fragment, ?string $method, int $headerCount): void
    {
        $opened = UniversalMime::open(UniversalMime::parse("Content-Type: message/sipfrag\r\n\r\n{$fragment}"));

        $this->assertInstanceOf(Message::class, $opened);
        $this->assertSame($method, $opened->startLine?->method);
        $this->assertCount($headerCount, $opened->headers);

        // Rewritten without adding anything (neither MIME-Version nor Content-Length without a body), folding aside.
        $unfolded = static fn(string $text): string => preg_replace('/\r\n[ \t]+/', ' ', $text) ?? $text;
        $this->assertSame(
            $unfolded(str_ends_with($fragment, "\r\n") ? $fragment : "{$fragment}\r\n"),
            $unfolded(UniversalMime::writeSipFragment($opened)),
        );
    }

    private function fixture(string $name): string
    {
        return (string) file_get_contents(__DIR__ . "/fixtures/rfc/{$name}");
    }

    /**
     * RFC 9112 §6.3 and RFC 7826 §18.17: on a reused connection, what follows a message
     * without an announced length is the next message.
     *
     * @return iterable<string, array{string, string, string}>
     */
    public static function consecutiveMessages(): iterable
    {
        yield 'HTTP requests' => ["GET / HTTP/1.1\r\nHost: a\r\n\r\n", "GET /2 HTTP/1.1\r\nHost: a\r\n\r\n", ''];
        yield 'RTSP requests' => ["OPTIONS rtsp://a/b RTSP/2.0\r\nCSeq: 1\r\n\r\n", "OPTIONS rtsp://a/c RTSP/2.0\r\nCSeq: 2\r\n\r\n", ''];
        yield 'RTSP responses' => ["RTSP/2.0 200 OK\r\nCSeq: 1\r\n\r\n", "RTSP/2.0 200 OK\r\nCSeq: 2\r\n\r\n", ''];
        yield '204 with Content-Length' => ["HTTP/1.1 204 No Content\r\nContent-Length: 5\r\n\r\n", "HTTP/1.1 200 OK\r\nContent-Length: 2\r\n\r\nok", ''];
        yield '100 then final response' => ["HTTP/1.1 100 Continue\r\n\r\n", "HTTP/1.1 200 OK\r\nContent-Length: 2\r\n\r\nok", ''];
    }

    #[DataProvider('consecutiveMessages')]
    public function testConsecutiveMessagesOnOneConnection(string $first, string $second, string $firstBody): void
    {
        $stream = new MemoryStream($first . $second);

        $this->assertSame($firstBody, UniversalMime::parse($stream)->body?->contents());
        $this->assertSame(strtok($second, "\r"), UniversalMime::parse($stream)->startLine?->raw);
    }

    /** RFC 9112 §6.3 (8): a response without a length runs until close. */
    public function testResponseWithoutLengthRunsToTheEnd(): void
    {
        $this->assertSame('fin', UniversalMime::parse("HTTP/1.1 200 OK\r\n\r\nfin")->body?->contents());
    }

    /**
     * RFC 9112 §3.2: the four request target forms, with the RFC's examples.
     *
     * @return iterable<string, array{string, string, string}>
     */
    public static function requestTargets(): iterable
    {
        yield 'origin-form' => ["GET /where?q=now HTTP/1.1\r\nHost: www.example.org\r\n\r\n", 'GET', '/where?q=now'];
        yield 'absolute-form' => ["GET http://www.example.org/pub/WWW/TheProject.html HTTP/1.1\r\n\r\n", 'GET', 'http://www.example.org/pub/WWW/TheProject.html'];
        yield 'authority-form' => ["CONNECT www.example.com:80 HTTP/1.1\r\nHost: www.example.com\r\n\r\n", 'CONNECT', 'www.example.com:80'];
        yield 'asterisk-form' => ["OPTIONS * HTTP/1.1\r\n\r\n", 'OPTIONS', '*'];
    }

    #[DataProvider('requestTargets')]
    public function testRequestTargetForms(string $raw, string $method, string $target): void
    {
        $message = UniversalMime::parse($raw);

        $this->assertSame($method, $message->startLine?->method);
        $this->assertSame($target, $message->startLine->target);
        $this->assertSame($raw, UniversalMime::write($message));
    }

    /** RFC 7578 §4.2, §4.4 and §4.6: named fields, file, default type and _charset_ field. */
    public function testMultipartFormData(): void
    {
        $body = "--AaB03x\r\n"
            . "Content-Disposition: form-data; name=\"_charset_\"\r\n\r\n"
            . "iso-8859-1\r\n"
            . "--AaB03x\r\n"
            . "Content-Disposition: form-data; name=\"user\"\r\n\r\n"
            . "Larry\r\n"
            . "--AaB03x\r\n"
            . "Content-Disposition: form-data; name=\"files\"; filename=\"file1.txt\"\r\n"
            . "Content-Type: text/plain\r\n\r\n"
            . "... contents of file1.txt ...\r\n"
            . "--AaB03x--\r\n";
        $message = UniversalMime::parse("POST /upload HTTP/1.1\r\nHost: example.com\r\n"
            . "Content-Type: multipart/form-data; boundary=AaB03x\r\nContent-Length: " . \strlen($body) . "\r\n\r\n{$body}");

        $names = array_map(static fn(Part $part): ?string => $part->headers->contentDisposition()?->getParam('name')?->value, $message->parts);
        $this->assertSame(['_charset_', 'user', 'files'], $names);
        $this->assertSame('iso-8859-1', $message->parts[0]->body->contents());
        $this->assertSame('Larry', $message->parts[1]->body->contents());
        $this->assertSame('file1.txt', $message->parts[2]->headers->contentDisposition()?->filename());
        $this->assertSame('... contents of file1.txt ...', $message->parts[2]->body->contents());
    }

    /**
     * RFC 6532 §3.5 and §3.7: a message/global has UTF-8 headers and, unlike
     * message/rfc822, may be base64-encoded.
     *
     * @return iterable<string, array{string}>
     */
    public static function globalMessageEncodings(): iterable
    {
        yield 'base64' => ['base64'];
        yield '8bit' => ['8bit'];
    }

    #[DataProvider('globalMessageEncodings')]
    public function testGlobalMessage(string $encoding): void
    {
        $inner = "From: Jöran <jöran@exämple.org>\r\nSubject: Grüße\r\nContent-Type: text/plain; charset=utf-8\r\n\r\nHallo\r\n";
        $raw = "From: a@example.com\r\nMIME-Version: 1.0\r\nContent-Type: multipart/mixed; boundary=b\r\n\r\n"
            . "--b\r\nContent-Type: message/global\r\nContent-Transfer-Encoding: {$encoding}\r\n\r\n"
            . ($encoding === 'base64' ? chunk_split(base64_encode($inner)) : $inner) . "--b--\r\n";

        foreach ([$raw, UniversalMime::write(UniversalMime::parse($raw))] as $message) {
            $enclosed = UniversalMime::open(UniversalMime::parse($message)->parts[0]);
            $this->assertInstanceOf(Message::class, $enclosed);
            $this->assertSame('Jöran <jöran@exämple.org>', $enclosed->headers->get('From')?->value);
            $this->assertSame('Grüße', $enclosed->headers->get('Subject')?->value);
            $this->assertSame('Hallo', rtrim($enclosed->textContents()));
        }
    }

    /** RFC 4975 §4 */
    public function testMsrpSend(): void
    {
        $raw = implode("\r\n", [
            'MSRP a786hjs2 SEND',
            'To-Path: msrp://biloxi.example.com:12763/kjhd37s2s20w2a;tcp',
            'From-Path: msrp://atlanta.example.com:7654/jshA7weztas;tcp',
            'Message-ID: 87652491',
            'Byte-Range: 1-25/25',
            'Content-Type: text/plain',
            '',
            'Hey Bob, are you there?',
            '-------a786hjs2$',
            '',
        ]);
        $message = UniversalMime::parse($raw);

        $this->assertSame('Hey Bob, are you there?', $message->body?->contents());
        $this->assertSame($raw, UniversalMime::write($message));
    }

    /** RFC 3862 §2 and §5 */
    public function testCpimEnvelope(): void
    {
        $raw = implode("\r\n", [
            'From: MR SANDERS <im:piglet@100akerwood.com>',
            'To: Depressed Donkey <im:eeyore@100akerwood.com>',
            'DateTime: 2000-12-13T13:40:00-08:00',
            'Subject: the weather will be fine today',
            'NS: MyFeatures <mid:MessageFeatures@id.foo.com>',
            'MyFeatures.VitalMessageOption: Confirmation-requested',
            '',
            'Content-type: text/xml; charset=utf-8',
            'Content-ID: <1234567890@foo.com>',
            '',
            '<body>Here is the text of my message.</body>',
        ]);
        $cpim = UniversalMime::parseCpim($raw);

        $this->assertSame('Confirmation-requested', $cpim->headers->get('MyFeatures.VitalMessageOption')?->value);
        $this->assertSame('text/xml', $cpim->content->contentType()->mime());
        $this->assertSame($raw, UniversalMime::writeCpim($cpim));
    }
}
