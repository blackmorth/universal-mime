<?php

declare(strict_types=1);

namespace UniversalMime\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UniversalMime\Model\ContentDisposition;
use UniversalMime\Model\ContentType;
use UniversalMime\Model\Message;
use UniversalMime\UniversalMime;
use UniversalMime\Wire\Header\EncodedWordDecoder;

/**
 * Cas tirés des exemples des RFC : en cas de doute, c'est le texte de la RFC qui tranche.
 * Tableau de couverture : docs/rfc.md
 */
final class RfcExamplesTest extends TestCase
{
    /** RFC 2045 §6.7 */
    public function testQuotedPrintableSoftBreaks(): void
    {
        $message = UniversalMime::parse(
            "Content-Transfer-Encoding: quoted-printable\r\n\r\n"
            . "Now's the time =\r\nfor all folk to come=\r\n to the aid of their country."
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

    /** RFC 2047 §2 et §8 */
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
            . ' title*1*=%2A%2A%2Afun%2A%2A%2A%20; title*2="isn\'t it!"'
        );

        $this->assertSame("This is even more ***fun*** isn't it!", $type->getParam('title')?->value);
        $this->assertSame('en', $type->getParam('title')->language);
    }

    /** RFC 6266 §5 */
    public function testExtendedFilenameIsPreferred(): void
    {
        $disposition = ContentDisposition::fromHeaderValue(
            'attachment; filename="EURO rates"; filename*=utf-8\'\'%e2%82%ac%20rates'
        );

        $this->assertSame('€ rates', $disposition->filename());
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

    /** RFC 3862 §2 et §5 */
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
