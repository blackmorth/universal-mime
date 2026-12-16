<?php

declare(strict_types=1);

namespace UniversalMime\Tests;

use PHPUnit\Framework\TestCase;
use UniversalMime\Attributes\TransferEncoding;
use UniversalMime\Encoding\Transfer\TransferDecoderInterface;
use UniversalMime\Encoding\Transfer\TransferEncodingRegistry;
use UniversalMime\Exception\ParseException;
use UniversalMime\Exception\WriteException;
use UniversalMime\Model\Body;
use UniversalMime\Model\CpimMessage;
use UniversalMime\Model\Header;
use UniversalMime\Model\HeaderBag;
use UniversalMime\Model\Message;
use UniversalMime\Model\Part;
use UniversalMime\Model\StartLine;
use UniversalMime\Parser\ParserFactory;
use UniversalMime\Parser\Stream\MemoryStream;
use UniversalMime\Parser\Stream\StreamInterface;
use UniversalMime\Parser\Stream\StreamReader;
use UniversalMime\UniversalMime;
use UniversalMime\Wire\Header\EncodedWordDecoder;

#[TransferEncoding('x-rot13')]
final class Rot13Decoder implements TransferDecoderInterface
{
    public function decode(StreamInterface $encoded): StreamInterface
    {
        return new MemoryStream(str_rot13(StreamReader::readAll($encoded)));
    }
}

final class UniversalMimeTest extends TestCase
{
    public function testMsrpSendCarryingCpim(): void
    {
        $cpim = new CpimMessage(
            new HeaderBag([new Header('From', '<sip:alice@example.com>'), new Header('NS', 'imdn <urn:ietf:params:imdn>'), new Header('imdn.Message-ID', '34jk')]),
            Part::text('Été'),
        );
        $written = UniversalMime::write(new Message(
            StartLine::msrpRequest('a786hjs2', 'SEND'),
            new HeaderBag([new Header('Message-ID', '1'), new Header('Content-Type', 'message/cpim')]),
            Body::fromString(UniversalMime::writeCpim($cpim)),
        ));
        $this->assertStringEndsWith("\r\n-------a786hjs2\$\r\n", $written);

        $stream = new MemoryStream($written . "MSRP b786hjs2 200 OK\r\nTo-Path: msrp://a\r\n-------b786hjs2+\r\n");
        $message = ParserFactory::message()->parse($stream);
        $opened = UniversalMime::open($message);

        $this->assertSame('SEND', $message->startLine?->method);
        $this->assertSame('$', $message->msrpFlag);
        $this->assertInstanceOf(CpimMessage::class, $opened);
        $this->assertSame('34jk', $opened->headers->get('imdn.message-id')?->value);
        $this->assertSame('Été', $opened->content->textContents());

        $response = ParserFactory::message()->parse($stream);
        $this->assertSame(200, $response->startLine?->statusCode);
        $this->assertSame('+', $response->msrpFlag);
        $this->assertSame('', $response->body?->contents());
    }

    public function testTruncatedMsrpIsRejected(): void
    {
        $this->expectException(ParseException::class);
        UniversalMime::parse("MSRP a786hjs2 SEND\r\nContent-Type: text/plain\r\n\r\nabc\r\n");
    }

    public function testMsrpBodyContainingItsEndLineIsRefused(): void
    {
        $this->expectException(WriteException::class);
        UniversalMime::write(new Message(
            StartLine::msrpRequest('a786hjs2', 'SEND'),
            new HeaderBag([]),
            Body::fromString("x\r\n-------a786hjs2$"),
        ));
    }

    public function testForwardedEmailAndDigest(): void
    {
        $inner = "Subject: inner\r\n\r\nbody";
        $message = UniversalMime::parse(
            "Content-Type: multipart/digest; boundary=b\r\n\r\n--b\r\n\r\n{$inner}\r\n"
            . "--b\r\nContent-Type: text/plain\r\n\r\nnot a message\r\n--b--",
        );
        $opened = UniversalMime::open($message->parts[0]);

        $this->assertSame('message/rfc822', $message->parts[0]->contentType()->mime());
        $this->assertInstanceOf(Message::class, $opened);
        $this->assertSame('inner', $opened->headers->get('Subject')?->value);
        $this->assertSame('body', $opened->body?->contents());
        $this->assertNull(UniversalMime::open($message->parts[1]));
    }

    public function testDeliveryStatus(): void
    {
        $message = UniversalMime::parse(
            "Content-Type: message/delivery-status\r\n\r\nReporting-MTA: dns; mx\r\n\r\n"
            . "Final-Recipient: rfc822; a@x\r\nStatus: 5.1.1\r\n\r\nFinal-Recipient: rfc822; b@x\r\nStatus: 2.0.0\r\n",
        );
        $status = UniversalMime::open($message);

        $this->assertInstanceOf(Message::class, $status);
        $this->assertSame('dns; mx', $status->headers->get('Reporting-MTA')?->value);
        $this->assertCount(2, $status->parts);
        $this->assertSame('2.0.0', $status->parts[1]->headers->get('Status')?->value);
    }

    public function testSignedPartsAreRewrittenByteForByte(): void
    {
        // Unusual case, folding and spaces: any normalisation would break the signature.
        $signed = "content-TYPE:  multipart/mixed;\r\n\tboundary=\"in\"\r\n\r\npreamble\r\n--in  \r\n\r\na =20\r\n--in--\r\nepilogue";
        $raw = "Content-Type: multipart/signed; boundary=out\r\nMIME-Version: 1.0\r\n\r\n"
            . "--out\r\n{$signed}\r\n--out\r\nContent-Type: application/pgp-signature\r\n\r\nSIG\r\n--out--\r\n";
        $message = UniversalMime::parse($raw);

        $this->assertSame($signed, $message->parts[0]->raw);
        $this->assertCount(1, $message->parts[0]->children);
        $this->assertSame($raw, UniversalMime::write($message));
    }

    public function testTextIsConvertedFromItsCharset(): void
    {
        $this->assertSame('é', UniversalMime::parse("Content-Type: text/plain; charset=iso-8859-1\r\n\r\n\xE9")->textContents());
        $this->assertSame('abc', UniversalMime::parse("\r\nabc")->textContents());
    }

    public function testCharacterSplitBetweenEncodedWords(): void
    {
        $bytes = (string) iconv('UTF-8', 'GB2312', '中文');
        $words = array_map(static fn(string $b): string => '=?GB2312?B?' . base64_encode($b) . '?=', [substr($bytes, 0, 1), substr($bytes, 1)]);

        $this->assertSame('a 中文 b', EncodedWordDecoder::decode('a ' . implode("\t", $words) . ' b'));
    }

    public function testUuencodeWithoutTrailingSpaces(): void
    {
        $body = "begin 644 a.txt\n#0V%T\n!80\n`\nend\n";

        $this->assertSame('Cata', UniversalMime::parse("Content-Transfer-Encoding: x-uuencode\n\n{$body}")->body?->contents());
    }

    public function testApplicationCanAddAnEncoding(): void
    {
        $parser = ParserFactory::message(TransferEncodingRegistry::withDefaults(Rot13Decoder::class));
        $message = $parser->parse(new MemoryStream("Content-Encoding: x-rot13\r\n\r\nnop"));

        $this->assertSame('abc', $message->body?->contents());
    }
}
