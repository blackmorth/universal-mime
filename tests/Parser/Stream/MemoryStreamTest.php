<?php

declare(strict_types=1);

namespace UniversalMime\Tests\Parser\Stream;

use PHPUnit\Framework\TestCase;
use UniversalMime\Parser\Stream\MemoryStream;

final class MemoryStreamTest extends TestCase
{
    public function testUnshiftOfReadDataStepsBack(): void
    {
        $stream = new MemoryStream('abcdef');
        $stream->read(3);
        $stream->unshift('bc');

        $this->assertSame('bcdef', $stream->read(10));
        $this->assertSame('abcdef', $stream->getContents());
    }

    public function testReadLineOnEmptyStreamReachesTheEnd(): void
    {
        $stream = new MemoryStream('');

        $this->assertNull($stream->readLine());
        $this->assertTrue($stream->eof());
    }

    public function testUnshiftOfOtherDataInsertsIt(): void
    {
        $stream = new MemoryStream('abcdef');
        $stream->read(3);
        $stream->unshift('XY');

        $this->assertSame('XYdef', $stream->read(10));
    }
}
