<?php

declare(strict_types=1);

namespace UniversalMime\Tests\Model;

use PHPUnit\Framework\TestCase;
use UniversalMime\Model\Header;

final class HeaderTest extends TestCase
{
    public function testHeaderStoresNameAndValue(): void
    {
        $h = new Header("Content-Type", "application/json");

        $this->assertSame("Content-Type", $h->name);
        $this->assertSame("application/json", $h->value);
    }

    public function testLowerName(): void
    {
        $h = new Header("CONTENT-TYPE", "text/plain");
        $this->assertSame("content-type", $h->lowerName());
    }

    public function testNameIsPrintableAsciiExceptColonOctetByOctet(): void
    {
        for ($octet = 0; $octet < 256; ++$octet) {
            $valid = $octet >= 0x21 && $octet <= 0x7E && $octet !== 0x3A;
            $this->assertSame($valid, Header::isValidName('X' . \chr($octet)), \sprintf('octet 0x%02X', $octet));
        }
        $this->assertFalse(Header::isValidName(''));
        $this->assertTrue(Header::isValidName('imdn.Message-ID'));
    }
}
