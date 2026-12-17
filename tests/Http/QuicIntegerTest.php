<?php

declare(strict_types=1);

namespace UniversalMime\Tests\Http;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UniversalMime\Http\QuicInteger;

/**
 * RFC 9000 §16 and appendix A.1.
 */
final class QuicIntegerTest extends TestCase
{
    /**
     * @return iterable<string, array{string, int}>
     */
    public static function rfcExamples(): iterable
    {
        yield 'eight octets' => ['c2197c5eff14e88c', 151288809941952652];
        yield 'four octets' => ['9d7f3e7d', 494878333];
        yield 'two octets' => ['7bbd', 15293];
        yield 'one octet' => ['25', 37];
    }

    #[DataProvider('rfcExamples')]
    public function testRfcExamples(string $hex, int $value): void
    {
        $bytes = (string) hex2bin($hex);

        $this->assertSame([$value, \strlen($bytes)], QuicInteger::read($bytes, 0));
        $this->assertSame($hex, bin2hex(QuicInteger::write($value)));
    }

    public function testTwoOctetsForASmallValueAreStillRead(): void
    {
        $this->assertSame([37, 2], QuicInteger::read("\x40\x25", 0));
    }

    /**
     * @return iterable<string, array{int, string}>
     */
    public static function boundaries(): iterable
    {
        yield 'largest on one octet' => [63, '3f'];
        yield 'smallest on two' => [64, '4040'];
        yield 'largest on two' => [16383, '7fff'];
        yield 'smallest on four' => [16384, '80004000'];
        yield 'largest on four' => [(1 << 30) - 1, 'bfffffff'];
        yield 'smallest on eight' => [1 << 30, 'c000000040000000'];
        yield 'largest on eight' => [(1 << 62) - 1, 'ffffffffffffffff'];
        yield 'zero' => [0, '00'];
    }

    #[DataProvider('boundaries')]
    public function testSizeChangesAtEachBoundary(int $value, string $hex): void
    {
        $this->assertSame($hex, bin2hex(QuicInteger::write($value)));
        $this->assertSame([$value, \strlen($hex) / 2], QuicInteger::read((string) hex2bin($hex), 0));
    }

    public function testReadsAtAnOffsetUpToTheLastOctet(): void
    {
        $this->assertSame([15293, 2], QuicInteger::read("xx\x7b\xbd", 2));
        $this->assertNull(QuicInteger::read("xx\x7b", 2), 'second octet missing');
        $this->assertNull(QuicInteger::read('xx', 2), 'nothing left');
        $this->assertNull(QuicInteger::read("\x9d\x7f\x3e", 0), 'four announced, three given');
    }
}
