<?php

declare(strict_types=1);

namespace UniversalMime\Tests\Reassembly;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UniversalMime\Exception\ParseException;
use UniversalMime\Model\Message;
use UniversalMime\Reassembly\PartialReassembler;
use UniversalMime\UniversalMime;

/**
 * message/partial reassembly (RFC 2046 §5.2.2): parameters and the reassembler's limits.
 */
final class PartialReassemblerTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidNumbers(): iterable
    {
        yield 'zero' => ['0'];
        yield 'leading zero' => ['01'];
        yield 'ten digits' => ['1234567890'];
        yield 'sign' => ['+1'];
        yield 'trailing text' => ['1x'];
    }

    #[DataProvider('invalidNumbers')]
    public function testInvalidNumberIsRefused(string $number): void
    {
        $this->expectException(ParseException::class);

        (new PartialReassembler())->add(self::fragment('a', $number, '1', 'x'));
    }

    public function testFragmentWithoutIdIsRefused(): void
    {
        $this->expectException(ParseException::class);

        (new PartialReassembler())->add(UniversalMime::parse("Content-Type: message/partial; number=1; total=1\r\n\r\nx"));
    }

    public function testOtherMessagesPassThrough(): void
    {
        $message = UniversalMime::parse("Content-Type: text/plain\r\n\r\nx");

        $this->assertSame($message, (new PartialReassembler())->add($message));
    }

    public function testNumberUpToTheTotalAndTotalUpToTheLimit(): void
    {
        $reassembler = new PartialReassembler(maxFragments: 3);
        $this->assertNull($reassembler->add(self::fragment('a', '3', '3', 'c')));
        $this->assertNull($reassembler->add(self::fragment('a', '1', null, "Subject: s\r\n\r\na")));
        $this->assertSame('abc', $reassembler->add(self::fragment('a', '2', null, 'b'))?->body?->contents());

        $this->expectException(ParseException::class);
        $reassembler->add(self::fragment('b', '3', '2', 'x'));
    }

    public function testNumberWithoutTotalIsBoundedByTheLimit(): void
    {
        $reassembler = new PartialReassembler(maxFragments: 3);
        $this->assertNull($reassembler->add(self::fragment('a', '3', null, 'x')));

        $this->expectExceptionMessage('in more than 3 fragments: raise maxFragments');
        $reassembler->add(self::fragment('a', '4', null, 'x'));
    }

    public function testPendingMessagesAreLimitedButKnownOnesGoOn(): void
    {
        $reassembler = new PartialReassembler(maxPendingMessages: 2);
        $reassembler->add(self::fragment('1', '1', '2', "Subject: one\r\n\r\n"));
        $reassembler->add(self::fragment('2', '1', '2', 'x'));
        $this->assertSame('one', $reassembler->add(self::fragment('1', '2', null, ''))?->headers->get('Subject')?->value);
        $reassembler->add(self::fragment('3', '1', '2', 'x'));

        $this->expectException(ParseException::class);
        $reassembler->add(self::fragment('4', '1', '2', 'x'));
    }

    public function testLengthMayReachTheLimitAndTheMessageIsForgottenBeyond(): void
    {
        $reassembler = new PartialReassembler(maxMessageLength: 10);
        $reassembler->add(self::fragment('a', '1', '3', '12345'));
        $reassembler->add(self::fragment('a', '1', '3', '12345')); // received twice, counted once
        $reassembler->add(self::fragment('a', '2', null, '67890'));

        try {
            $reassembler->add(self::fragment('a', '3', null, 'X'));
            $this->fail('An eleventh octet was accepted.');
        } catch (ParseException) {
        }

        $this->assertNull($reassembler->add(self::fragment('a', '3', null, 'X')), 'starts again from nothing');
    }

    public function testCompletedMessageIsForgotten(): void
    {
        $reassembler = new PartialReassembler();
        $this->assertInstanceOf(Message::class, $reassembler->add(self::fragment('a', '1', '1', "\r\nx")));

        $this->assertNull($reassembler->add(self::fragment('a', '1', '2', "\r\nx")), 'same id, new message of two fragments');
    }

    private static function fragment(string $id, string $number, ?string $total, string $body): Message
    {
        $total = $total === null ? '' : "; total={$total}";

        return UniversalMime::parse("Subject: outer\r\nContent-Type: message/partial; id=\"{$id}\"; number={$number}{$total}\r\n\r\n{$body}");
    }
}
