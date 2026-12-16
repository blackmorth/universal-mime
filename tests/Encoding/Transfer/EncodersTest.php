<?php

declare(strict_types=1);

namespace UniversalMime\Tests\Encoding\Transfer;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UniversalMime\Encoding\Transfer\Base64StreamDecoder;
use UniversalMime\Encoding\Transfer\DeflateStreamDecoder;
use UniversalMime\Encoding\Transfer\TransferEncoderRegistry;
use UniversalMime\Encoding\Transfer\TransferEncodingRegistry;
use UniversalMime\Parser\Stream\MemoryStream;
use UniversalMime\Parser\Stream\StreamReader;

final class EncodersTest extends TestCase
{
    #[DataProvider('encodingsAndContents')]
    public function testDecoderReversesEncoder(string $encoding, string $contents): void
    {
        $encoded = TransferEncoderRegistry::withDefaults()->get($encoding)?->encode($contents);
        self::assertNotNull($encoded);
        $decoded = TransferEncodingRegistry::withDefaults()->get($encoding)->decode(new MemoryStream($encoded));

        $this->assertSame($contents, StreamReader::readAll($decoded));

        if (\in_array($encoding, ['base64', 'quoted-printable'], true)) {
            $this->assertDoesNotMatchRegularExpression('/[^\r\n]{77}|[^\x20-\x7E\r\n]/', $encoded);
        }
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function encodingsAndContents(): iterable
    {
        $contents = [
            'empty' => '',
            'every octet' => implode('', array_map(chr(...), range(0, 255))),
            'trailing spaces' => "a  \r\nb\t\r\nc  ",
            'long line ending with a space' => str_repeat('a', 75) . ' ',
            'lone LF and CR' => "a\nb\rc\r\n",
            'accents' => str_repeat('é=', 100),
        ];
        foreach (['7bit', 'base64', 'quoted-printable', 'gzip', 'deflate', 'x-uuencode'] as $encoding) {
            foreach ($contents as $name => $value) {
                yield "{$encoding}, {$name}" => [$encoding, $value];
            }
        }
    }

    #[DataProvider('damagedBase64')]
    public function testDamagedBase64KeepsWhatIsReadable(string $encoded, string $expected): void
    {
        $this->assertSame($expected, StreamReader::readAll((new Base64StreamDecoder())->decode(new MemoryStream($encoded))));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function damagedBase64(): array
    {
        return [
            'concatenated blocks' => ['YQ==Yg==', 'ab'],
            'extra character' => ['SGVsbG8hA', 'Hello!'],
        ];
    }

    public function testRawDeflate(): void
    {
        $decoded = (new DeflateStreamDecoder())->decode(new MemoryStream((string) gzdeflate('data')));

        $this->assertSame('data', StreamReader::readAll($decoded));
    }
}
