<?php

declare(strict_types=1);

namespace UniversalMime\Tests\Text;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UniversalMime\UniversalMime;

/** RFC 7303 §3.2: BOM, then charset, then encoding declaration, otherwise UTF-8. */
final class XmlTextTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function documents(): iterable
    {
        yield 'declaration only' => ['application/xml', "<?xml version=\"1.0\" encoding=\"ISO-8859-1\"?><a>\xE9</a>", '<?xml version="1.0" encoding="UTF-8"?><a>é</a>'];
        yield 'charset before the declaration' => ['text/xml; charset=windows-1252', "<?xml version='1.0' encoding='utf-8'?><a>\x80</a>", "<?xml version='1.0' encoding='UTF-8'?><a>€</a>"];
        yield 'UTF-16 BOM before the charset' => ['application/soap+xml; charset=iso-8859-1', "\xFF\xFE" . mb_convert_encoding('<a>é</a>', 'UTF-16LE', 'UTF-8'), '<a>é</a>'];
        yield 'UTF-8 BOM removed' => ['application/xml', "\xEF\xBB\xBF<a>é</a>", '<a>é</a>'];
        yield 'nothing: UTF-8' => ['application/atom+xml', '<a>é</a>', '<a>é</a>'];
    }

    #[DataProvider('documents')]
    public function testEncodingIsFoundInPriorityOrder(string $type, string $bytes, string $utf8): void
    {
        $part = UniversalMime::parse("Content-Type: {$type}\r\nContent-Transfer-Encoding: binary\r\n\r\n{$bytes}");

        $this->assertSame($utf8, $part->textContents());
    }
}
