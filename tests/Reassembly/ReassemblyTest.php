<?php

declare(strict_types=1);

namespace UniversalMime\Tests\Reassembly;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UniversalMime\Exception\ParseException;
use UniversalMime\Model\Header;
use UniversalMime\Model\HeaderBag;
use UniversalMime\Model\Message;
use UniversalMime\Model\Part;
use UniversalMime\Model\StartLine;
use UniversalMime\Reassembly\MsrpChunker;
use UniversalMime\Reassembly\MsrpReassembler;
use UniversalMime\Reassembly\PartialReassembler;
use UniversalMime\UniversalMime;

final class ReassemblyTest extends TestCase
{
    /** RFC 4975 §5.1, figure 3 */
    public function testMsrpRfcExample(): void
    {
        $reassembler = new MsrpReassembler();

        $this->assertNull($reassembler->add($this->chunk('abcd', '1-*/8', '+')));
        $message = $reassembler->add($this->chunk('EFGH', '5-8/8', '$'));

        $this->assertSame('abcdEFGH', $message?->body?->contents());
        $this->assertSame('1-8/8', $message->headers->get('Byte-Range')?->value);
    }

    public function testMsrpOutOfOrderLastReceivedWins(): void
    {
        $reassembler = new MsrpReassembler();

        $this->assertNull($reassembler->add($this->chunk('ghi', '7-9/9', '$')));
        $this->assertNull($reassembler->add($this->chunk('xxxx', '1-*/9', '+')));
        $this->assertNull($reassembler->add($this->chunk('abc', '1-*/9', '+')));

        $this->assertSame('abcdefghi', $reassembler->add($this->chunk('def', '4-*/9', '+'))?->body?->contents());
    }

    public function testMsrpSplitThenJoined(): void
    {
        $file = random_bytes(10000);
        $message = Message::withContent(
            StartLine::msrpRequest('a786hjs2', 'SEND'),
            new HeaderBag([new Header('Message-ID', '1')]),
            Part::multipart('mixed', Part::text('Été'), Part::attachment($file, 'a.bin'))
        );

        $chunks = (new MsrpChunker())->split($message);
        $this->assertGreaterThan(5, \count($chunks));
        shuffle($chunks);

        $reassembler = new MsrpReassembler();
        $joined = null;
        foreach ($chunks as $chunk) {
            $this->assertNull($joined);
            $joined = $reassembler->add(UniversalMime::parse(UniversalMime::write($chunk)));
        }

        $this->assertSame('Été', $joined?->parts[0]->textContents());
        $this->assertSame($file, $joined->parts[1]->body->contents());
    }

    public function testShortMsrpMessageIsNotSplit(): void
    {
        $message = $this->chunk('abc', '1-3/3', '$');

        $this->assertCount(1, (new MsrpChunker())->split($message));
        $this->assertSame($message, (new MsrpReassembler())->add($message));
    }

    public function testAbortedMsrpMessageIsForgotten(): void
    {
        $reassembler = new MsrpReassembler(maxPendingMessages: 1);
        $reassembler->add($this->chunk('abcd', '1-*/8', '+'));

        $this->assertNull($reassembler->add($this->chunk('', '5-*/8', '#')));
        $this->assertNull($reassembler->add($this->chunk('abcd', '1-*/8', '+', 'other')));
    }

    #[DataProvider('abusiveRanges')]
    public function testMsrpRefusesAbuse(string $range): void
    {
        $this->expectException(ParseException::class);
        (new MsrpReassembler(maxMessageLength: 1000))->add($this->chunk('a', $range, '+'));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function abusiveRanges(): array
    {
        return ['position lointaine' => ['999999999999-*/*'], 'zéro' => ['0-1/1'], 'texte' => ['a-b/c']];
    }

    /** RFC 2046 §5.2.2.2, avec un troisième fragment et dans le désordre. */
    public function testPartialEmail(): void
    {
        $fragment = static fn (int $number, string $total, string $subject, string $body): Message => UniversalMime::parse(
            "X-Weird-Header-1: Foo\r\nFrom: Bill@host.com\r\nTo: joe@otherhost.com\r\n"
            . "Subject: {$subject}\r\nMessage-ID: <id{$number}@host.com>\r\nMIME-Version: 1.0\r\n"
            . "Content-type: message/partial; id=\"ABC@host.com\"; number={$number}{$total}\r\n\r\n{$body}"
        );
        $first = "X-Weird-Header-1: Bar\r\nX-Weird-Header-2: Hello\r\nMessage-ID: <anotherid@foo.com>\r\nSubject: Audio mail\r\n"
            . "MIME-Version: 1.0\r\nContent-type: audio/basic\r\nContent-transfer-encoding: base64\r\n\r\nAAEC\r\n";

        $reassembler = new PartialReassembler();
        $this->assertNull($reassembler->add($fragment(3, '; total=3', 'part 3', "BgcI\r\n")));
        $this->assertNull($reassembler->add($fragment(1, '', 'part 1', $first)));
        $this->assertNull($reassembler->add($fragment(1, '', 'part 1', $first)));
        $message = $reassembler->add($fragment(2, '', 'part 2', "AwQF\r\n"));

        $this->assertSame("\0\1\2\3\4\5\6\7\x08", $message?->body?->contents());
        $this->assertSame('Audio mail', $message->headers->get('Subject')?->value);
        $this->assertSame('<anotherid@foo.com>', $message->headers->get('Message-ID')?->value);
        $this->assertSame('audio/basic', $message->contentType()->mime());
        $this->assertSame('Bill@host.com', $message->headers->get('From')?->value);
        $this->assertSame('Foo', $message->headers->get('X-Weird-Header-1')?->value);
        $this->assertFalse($message->headers->has('X-Weird-Header-2'));
    }

    public function testPartialRefusesContradictoryTotals(): void
    {
        $reassembler = new PartialReassembler();
        $reassembler->add(UniversalMime::parse("Content-Type: message/partial; id=a; number=1; total=3\r\n\r\nx"));

        $this->expectException(ParseException::class);
        $reassembler->add(UniversalMime::parse("Content-Type: message/partial; id=a; number=2; total=2\r\n\r\nx"));
    }

    public function testPartialNamesTheFragmentLimit(): void
    {
        $this->expectExceptionMessage('maxFragments');
        (new PartialReassembler(maxFragments: 2))->add(
            UniversalMime::parse("Content-Type: message/partial; id=a; number=3\r\n\r\nx")
        );
    }

    private function chunk(string $body, string $range, string $flag, string $id = '4564dpWd'): Message
    {
        return UniversalMime::parse(
            "MSRP dkei38sd SEND\r\nMessage-ID: {$id}\r\nByte-Range: {$range}\r\nContent-Type: text/plain\r\n\r\n"
            . "{$body}\r\n-------dkei38sd{$flag}\r\n"
        );
    }
}
