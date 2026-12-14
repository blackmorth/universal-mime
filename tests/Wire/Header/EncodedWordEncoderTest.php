<?php

declare(strict_types=1);

namespace UniversalMime\Tests\Wire\Header;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UniversalMime\Wire\Header\EncodedWordDecoder;
use UniversalMime\Wire\Header\EncodedWordEncoder;

final class EncodedWordEncoderTest extends TestCase
{
    #[DataProvider('texts')]
    public function testTextIsReadBackUnchanged(string $text): void
    {
        $encoded = EncodedWordEncoder::encodeText($text);

        $this->assertDoesNotMatchRegularExpression('/[^\x20-\x7E]|=\?[^ ]{74}/', $encoded);
        $this->assertSame($text, EncodedWordDecoder::decode($encoded));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function texts(): array
    {
        return [
            'ASCII' => ['Hello  world'],
            'mots voisins' => ['Réunion décalée à  midi, ok'],
            'guillemets' => ['Il dit "été" (oui)'],
            'long sans espace' => [str_repeat('日本語', 40)],
            'ressemble à un encoded-word' => ['voir =?UTF-8?Q?x?= ici'],
            'octets invalides' => ["abc \xE9\xE8"],
        ];
    }

    public function testOnlyDisplayNamesAreEncodedInAddresses(): void
    {
        $encoded = EncodedWordEncoder::encodeAddresses(
            '"Dupont, Élodie" <elodie@example.com>, "Smith, J." <j@example.com>, Zoé Noël <zoé@example.com>'
        );

        $this->assertSame(
            '=?UTF-8?B?RHVwb250LCDDiWxvZGll?= <elodie@example.com>, "Smith, J." <j@example.com>, '
                . EncodedWordEncoder::encode('Zoé Noël') . ' <zoé@example.com>',
            $encoded
        );
    }

    public function testUnknownCharsetDoesNotFail(): void
    {
        $this->assertSame('abc', EncodedWordDecoder::decode('=?x-nope?Q?abc?='));
        $this->assertSame('é', EncodedWordDecoder::decode('=?iso-8859-1*fr?Q?=E9?='));
    }
}
