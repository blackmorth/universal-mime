<?php

declare(strict_types=1);

namespace UniversalMime\Tests\Wire\Header;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UniversalMime\UniversalMime;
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

    public function testLongNameIsCutBetweenWords(): void
    {
        preg_match_all('/=\?\S+?\?=/', EncodedWordEncoder::encode('Éloïse Dupont-Martin de la Fontaine'), $words);

        $this->assertSame(['Éloïse Dupont-Martin de la ', 'Fontaine'], array_map(EncodedWordDecoder::decode(...), $words[0]));
    }

    /**
     * Cas trouvés par le stress test : réécrire une fois doit suffire (write∘parse idempotent).
     */
    #[DataProvider('addressHeaders')]
    public function testRewritingAddressesIsStable(string $header): void
    {
        $once = UniversalMime::write(UniversalMime::parse("{$header}\r\n\r\nx"));

        $this->assertSame($once, UniversalMime::write(UniversalMime::parse($once)));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function addressHeaders(): array
    {
        return [
            'mot encodé collé' => ['To: a=?UTF-8?B?w6k=?=b <a@example.com>'],
            'point dans le nom' => ["From: \"Joe Q. Publi\xE3\" <j@example.com>"],
            'nom sans guillemets' => ["From: Manal A\x89ccount <m@example.com>"],
            'guillemet jamais refermé' => ["From: \"\xECJoe Qbl. Publ"],
            'mot encodé suivi d\'un point' => ['To: Sm, =?unknown-8bit?B?SGVsbG/x?=.'],
            'quoted-string collée à la suite' => ["To: \"Gi\xE9nt\"rtsp://example.com"],
            'guillemet non refermé après un nom' => ["Reply-To: k \"\xE6Mary Smith"],
            'mot encodé finissant par une espace' => ['Subject: =?UTF-8?Q?Ejemplo_pr=C3=A1ctico_de_mensaje_?='],
            'guillemet collé à un mot' => ["From: Pete <p@x>, 19=1\"\r\n s\xF0rc"],
        ];
    }

    public function testUnknownCharsetDoesNotFail(): void
    {
        $this->assertSame('abc', EncodedWordDecoder::decode('=?x-nope?Q?abc?='));
        $this->assertSame('é', EncodedWordDecoder::decode('=?iso-8859-1*fr?Q?=E9?='));
    }
}
