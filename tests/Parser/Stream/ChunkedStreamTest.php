<?php

declare(strict_types=1);

namespace UniversalMime\Tests\Parser\Stream;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UniversalMime\Exception\ParseException;
use UniversalMime\Parser\Stream\ChunkedStream;
use UniversalMime\Parser\Stream\MemoryStream;
use UniversalMime\Parser\Stream\StreamReader;

final class ChunkedStreamTest extends TestCase
{
    public function testDecodesChunksAndLeavesNextMessageUnread(): void
    {
        $inner = new MemoryStream("4;ext=1\r\nWiki\r\nA\r\npedia in\r\n\r\n0\r\nX-Trailer: 1\r\n\r\nNEXT");

        $this->assertSame("Wikipedia in\r\n", StreamReader::readAll(new ChunkedStream($inner)));
        $this->assertSame('NEXT', $inner->read(10));
    }

    public function testReadLineSpansChunksAndAcceptsUnshift(): void
    {
        $stream = new ChunkedStream(new MemoryStream("2\r\nab\r\n5\r\nc\ndef\r\n0\r\n\r\n"));

        $this->assertSame("abc\n", $stream->readLine());
        $stream->unshift("abc\n");
        $this->assertSame("abc\n", $stream->readLine());
        $this->assertSame('def', $stream->readLine());
        $this->assertNull($stream->readLine());
        $this->assertTrue($stream->eof());
    }

    #[DataProvider('invalidBodies')]
    public function testRejectsInvalidFraming(string $body): void
    {
        $this->expectException(ParseException::class);
        StreamReader::readAll(new ChunkedStream(new MemoryStream($body)));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidBodies(): array
    {
        return [
            'vide' => [''],
            'taille non hexadécimale' => ["zz\r\nabc\r\n0\r\n\r\n"],
            'taille négative' => ["-1\r\nabc\r\n0\r\n\r\n"],
            'taille démesurée' => ["FFFFFFFFFFFFFFFFF\r\nabc\r\n0\r\n\r\n"],
            'chunk tronqué' => ["5\r\nabc"],
            'chunk plus long que prévu' => ["2\r\nabc\r\n0\r\n\r\n"],
            'dernier chunk absent' => ["3\r\nabc\r\n"],
        ];
    }
}
