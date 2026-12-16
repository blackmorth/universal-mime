<?php

declare(strict_types=1);

namespace UniversalMime\Tests\Model;

use PHPUnit\Framework\TestCase;
use UniversalMime\Model\Header;
use UniversalMime\Model\HeaderBag;

final class HeaderBagTest extends TestCase
{
    public function testHeaderBagIndexesHeadersByLowerName(): void
    {
        $h1 = new Header("Content-Type", "text/plain");
        $h2 = new Header("CONTENT-TYPE", "application/json");

        $bag = new HeaderBag([$h1, $h2]);

        $this->assertSame($h1, $bag->get("Content-Type"));
        $this->assertSame($h1, $bag->get("content-type"));
        $this->assertSame([$h1, $h2], $bag->all("content-type"));
    }

    public function testHeaderBagIsImmutable(): void
    {
        $h1 = new Header("A", "1");
        $bag = new HeaderBag([$h1]);

        $out = $bag->headers();
        $out[] = new Header("B", "2");

        // The bag must not change
        $this->assertCount(1, $bag);
    }

    public function testIteratorWorks(): void
    {
        $h1 = new Header("A", "1");
        $h2 = new Header("B", "2");

        $bag = new HeaderBag([$h1, $h2]);
        $collected = [];

        foreach ($bag as $h) {
            $collected[] = $h;
        }

        $this->assertSame([$h1, $h2], $collected);
    }

    public function testRepeatedHeadersKeepTheirOrder(): void
    {
        $via = [new Header('Via', 'a'), new Header('via', 'b'), new Header('VIA', 'c')];
        $bag = new HeaderBag([$via[0], new Header('To', 't'), $via[1], $via[2]]);

        $this->assertSame($via[0], $bag->get('Via'));
        $this->assertSame($via, $bag->all('Via'));
        $this->assertSame([$bag->get('To')], $bag->all('to'));
        $this->assertSame([], $bag->all('From'));
    }

    /** A header repeated many times (Received…) must not make the index quadratic. */
    public function testManyRepeatsStayLinear(): void
    {
        $bag = new HeaderBag(array_fill(0, 100000, new Header('Received', 'x')));

        $this->assertCount(100000, $bag->all('received'));
    }
}
