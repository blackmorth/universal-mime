<?php

declare(strict_types=1);

namespace UniversalMime\Tests\Http;

use PHPUnit\Framework\TestCase;
use UniversalMime\Exception\ParseException;
use UniversalMime\Http\Compression\QpackDecoder;
use UniversalMime\Http\Compression\QpackEncoder;
use UniversalMime\Model\Header;

final class QpackTest extends TestCase
{
    /** RFC 9204, annexe B : une seule connexion, du premier au dernier exemple. */
    public function testRfcExamples(): void
    {
        $decoder = new QpackDecoder(220);

        // B.1
        $this->assertSame([':path=/index.html'], $this->decode($decoder, 0, '0000510b2f696e6465782e68746d6c'));
        $this->assertSame('', $decoder->takeDecoderStream());

        // B.2, avec le bloc reçu avant ses entrées, puis des instructions coupées en deux
        $this->assertTrue($decoder->isBlocked($this->bytes('03811011')));
        $instructions = $this->bytes('3fbd01c00f7777772e6578616d706c652e636f6dc10c2f73616d706c652f70617468');
        $decoder->feedEncoderStream(substr($instructions, 0, 10));
        $decoder->feedEncoderStream(substr($instructions, 10));
        $this->assertSame([':authority=www.example.com', ':path=/sample/path'], $this->decode($decoder, 4, '03811011'));
        $this->assertSame('84', bin2hex($decoder->takeDecoderStream()));

        // B.3
        $decoder->feedEncoderStream($this->bytes('4a637573746f6d2d6b65790c637573746f6d2d76616c7565'));
        $this->assertSame('01', bin2hex($decoder->takeDecoderStream()));

        // B.4
        $this->assertTrue($decoder->isBlocked($this->bytes('050080c181')));
        $decoder->cancelStream(8);
        $this->assertSame('48', bin2hex($decoder->takeDecoderStream()));
        $decoder->feedEncoderStream($this->bytes('02'));
        $this->assertSame(
            [':authority=www.example.com', ':path=/', 'custom-key=custom-value'],
            $this->decode($decoder, 8, '050080c181')
        );

        // B.5 : la plus ancienne entrée est évincée
        $decoder->feedEncoderStream($this->bytes('810d637573746f6d2d76616c756532'));
        $this->assertSame(['custom-key=custom-value2'], $this->decode($decoder, 12, '060080'));
    }

    public function testEncoderIsReversedByDecoder(): void
    {
        $fields = [
            new Header(':status', '200'),
            new Header('content-type', 'text/x-odd'),
            new Header('authorization', 'secret'),
            new Header('x-long-name-beyond-the-prefix', str_repeat('é"', 200)),
        ];
        $decoded = $this->decode(new QpackDecoder(), 0, bin2hex((new QpackEncoder())->encode($fields)));

        $this->assertSame(array_map(static fn (Header $h): string => "{$h->name}={$h->value}", $fields), $decoded);
    }

    public function testRejectsTableLargerThanAnnounced(): void
    {
        $this->expectException(ParseException::class);
        (new QpackDecoder(100))->feedEncoderStream($this->bytes('3fbd01'));
    }

    public function testRejectsReferenceWithoutDynamicTable(): void
    {
        $this->expectException(ParseException::class);
        $this->decode(new QpackDecoder(), 0, '03811011');
    }

    /**
     * @return list<string>
     */
    private function decode(QpackDecoder $decoder, int $streamId, string $hex): array
    {
        return array_map(
            static fn (Header $h): string => "{$h->name}={$h->value}",
            $decoder->decode($streamId, $this->bytes($hex))
        );
    }

    private function bytes(string $hex): string
    {
        return (string) hex2bin($hex);
    }
}
