<?php

declare(strict_types=1);

namespace UniversalMime\Tests\Http;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UniversalMime\Exception\ParseException;
use UniversalMime\Http\Compression\PrimitiveEncoder as Encode;
use UniversalMime\Http\Compression\QpackDecoder;
use UniversalMime\Model\Header;

/**
 * Every QPACK representation (RFC 9204 §3.2, §4.3, §4.4, §4.5) with indexes large enough to
 * overflow their prefix, which the appendix B examples never do.
 */
final class QpackDynamicTableTest extends TestCase
{
    private const CAPACITY = 4096;

    public function testEncoderInstructionsWithMultiOctetIndexes(): void
    {
        $decoder = $this->decoderWithEntries(70);

        $decoder->feedEncoderStream(
            Encode::integer(self::CAPACITY, 5, 0x20)                    // set capacity, at the limit
            . Encode::integer(35, 5)                                    // duplicate k34
            . Encode::integer(65, 6, 0x80) . Encode::string('dyn', 7)   // name of k5, new value
            . Encode::integer(90, 6, 0xC0) . Encode::string('stat', 7), // static 90: origin
        );

        $this->assertSame(
            ['k34=v34', 'k5=dyn', 'origin=stat'],
            $this->decode($decoder, 0, $this->prefix(73, 73) . Encode::integer(2, 6, 0x80) . Encode::integer(1, 6, 0x80) . Encode::integer(0, 6, 0x80)),
        );
    }

    public function testFieldLinesOfEveryKind(): void
    {
        $decoder = $this->decoderWithEntries(70);

        // Base 50, below the 70 entries: indexes 50 to 69 are post-base.
        $block = $this->prefix(70, 50)
            . Encode::integer(40, 6, 0x80)                                   // indexed dynamic: absolute 9
            . Encode::integer(98, 6, 0xC0)                                   // indexed static 98: x-frame-options=sameorigin
            . Encode::integer(17, 4, 0x10)                                   // indexed post-base: absolute 67
            . Encode::integer(20, 4, 0x40) . Encode::string('a', 7)          // literal, dynamic name: absolute 29
            . Encode::integer(20, 4, 0x50) . Encode::string('b', 7)          // literal, static name 20: :method
            . Encode::integer(10, 3) . Encode::string('c', 7)                // literal, post-base name: absolute 60
            . Encode::string('own-name', 3, 0x20) . Encode::string('d', 7);  // literal name

        $this->assertSame(
            ['k9=v9', 'x-frame-options=sameorigin', 'k67=v67', 'k29=a', ':method=b', 'k60=c', 'own-name=d'],
            $this->decode($decoder, 0, $block),
        );
    }

    public function testDecoderStreamAcknowledgesSectionsInsertsAndCancellations(): void
    {
        $decoder = $this->decoderWithEntries(70);
        $this->assertSame(Encode::integer(70, 6), $decoder->takeDecoderStream());
        $this->assertSame('', $decoder->takeDecoderStream());

        $decoder->feedEncoderStream(Encode::string('late', 5, 0x40) . Encode::string('x', 7));
        $this->decode($decoder, 200, $this->prefix(71, 71) . Encode::integer(0, 6, 0x80));
        $this->decode($decoder, 3, $this->prefix(70, 70) . Encode::integer(0, 6, 0x80));
        $this->decode($decoder, 5, "\x00\x00" . Encode::integer(1, 6, 0xC0)); // no dynamic reference: no acknowledgement
        $decoder->cancelStream(300);

        $this->assertSame(
            Encode::integer(200, 7, 0x80) . Encode::integer(3, 7, 0x80) . Encode::integer(300, 6, 0x40),
            $decoder->takeDecoderStream(),
            'the section acknowledgement of the last insert counts as its increment',
        );
    }

    public function testRequiredInsertCountWrapsAroundTwiceTheTable(): void
    {
        $decoder = new QpackDecoder(220); // 6 entries at most, counts sent modulo 12
        $decoder->feedEncoderStream(Encode::integer(220, 5, 0x20));
        for ($i = 0; $i < 14; $i++) {
            $decoder->feedEncoderStream(Encode::string("k{$i}", 5, 0x40) . Encode::string('v', 7));
        }

        $this->assertSame(['k13=v'], $this->decode($decoder, 0, Encode::integer(14 % 12 + 1, 8) . "\x00" . Encode::integer(0, 6, 0x80)));
        $this->assertFalse($decoder->isBlocked(Encode::integer(14 % 12 + 1, 8) . "\x00"));
        $this->assertTrue($decoder->isBlocked(Encode::integer(15 % 12 + 1, 8) . "\x00"), 'one entry still to come');
    }

    /**
     * @return iterable<string, array{int, string}>
     */
    public static function invalidBlocks(): iterable
    {
        // Table of 6 entries (counts modulo 12), 2 inserted.
        yield 'count beyond twice the table' => [2, Encode::integer(13, 8) . "\x00"];
        yield 'count of zero after wrapping' => [0, Encode::integer(1, 8) . "\x00"];
        yield 'count ahead of the table' => [0, Encode::integer(8, 8) . "\x00"];
        yield 'negative base' => [2, Encode::integer(3, 8) . Encode::integer(2, 7, 0x80)];
        yield 'post-base reference to the count itself' => [2, Encode::integer(2, 8) . "\x00" . Encode::integer(0, 4, 0x10)];
        yield 'unknown static index' => [2, "\x00\x00" . Encode::integer(99, 6, 0xC0)];
        yield 'truncated' => [2, Encode::integer(3, 8)];
    }

    #[DataProvider('invalidBlocks')]
    public function testInvalidBlocks(int $inserted, string $block): void
    {
        $decoder = new QpackDecoder(220);
        $decoder->feedEncoderStream(Encode::integer(220, 5, 0x20));
        for ($i = 0; $i < $inserted; $i++) {
            $decoder->feedEncoderStream(Encode::string("k{$i}", 5, 0x40) . Encode::string('v', 7));
        }

        $this->expectException(ParseException::class);
        $decoder->decode(0, $block);
    }

    public function testEntryAsLargeAsTheTableFitsOneMoreDoesNot(): void
    {
        $decoder = new QpackDecoder(64);
        $decoder->feedEncoderStream(Encode::integer(64, 5, 0x20) . Encode::string('n', 5, 0x40) . Encode::string(str_repeat('v', 31), 7));
        $this->assertSame(Encode::integer(1, 6), $decoder->takeDecoderStream());

        $this->expectException(ParseException::class);
        $decoder->feedEncoderStream(Encode::string('n', 5, 0x40) . Encode::string(str_repeat('v', 32), 7));
    }

    public function testCapacityAboveTheAnnouncedLimitIsRejected(): void
    {
        $this->expectException(ParseException::class);

        (new QpackDecoder(self::CAPACITY))->feedEncoderStream(Encode::integer(self::CAPACITY + 1, 5, 0x20));
    }

    public function testInstructionCutAnywhereIsReadOnceWhole(): void
    {
        $instructions = Encode::integer(self::CAPACITY, 5, 0x20) . Encode::string('cut-name', 5, 0x40) . Encode::string(str_repeat('v', 200), 7);
        $decoder = new QpackDecoder(self::CAPACITY);
        foreach (str_split($instructions, 7) as $piece) {
            $decoder->feedEncoderStream($piece);
        }

        $this->assertSame(['cut-name=' . str_repeat('v', 200)], $this->decode($decoder, 0, "\x02\x00\x80"));
    }

    public function testPendingInstructionIsBoundedByTheTable(): void
    {
        $decoder = new QpackDecoder(100);
        $start = Encode::string('n', 5, 0x40) . Encode::integer(1000, 7); // announces a long value
        $decoder->feedEncoderStream($start . str_repeat('v', 164 - \strlen($start))); // 164 octets waiting: the limit

        $this->expectException(ParseException::class);
        $decoder->feedEncoderStream('v');
    }

    private function decoderWithEntries(int $count): QpackDecoder
    {
        $decoder = new QpackDecoder(self::CAPACITY);
        $instructions = Encode::integer(self::CAPACITY, 5, 0x20);
        for ($i = 0; $i < $count; $i++) {
            $instructions .= Encode::string("k{$i}", 5, 0x40) . Encode::string("v{$i}", 7);
        }
        $decoder->feedEncoderStream($instructions);

        return $decoder;
    }

    /**
     * Field section prefix (§4.5.1): required insert count, sent modulo twice the table, and base.
     */
    private function prefix(int $requiredInsertCount, int $base): string
    {
        $encoded = Encode::integer($requiredInsertCount % (2 * intdiv(self::CAPACITY, 32)) + 1, 8);

        return $encoded . ($base >= $requiredInsertCount
            ? Encode::integer($base - $requiredInsertCount, 7)
            : Encode::integer($requiredInsertCount - $base - 1, 7, 0x80));
    }

    /**
     * @return list<string>
     */
    private function decode(QpackDecoder $decoder, int $streamId, string $block): array
    {
        return array_map(static fn(Header $field): string => "{$field->name}={$field->value}", $decoder->decode($streamId, $block));
    }
}
