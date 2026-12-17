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
            'adjacent words' => ['Réunion décalée à  midi, ok'],
            'quotes' => ['Il dit "été" (oui)'],
            'long without a space' => [str_repeat('日本語', 40)],
            'looks like an encoded-word' => ['voir =?UTF-8?Q?x?= ici'],
            'invalid octets' => ["abc \xE9\xE8"],
        ];
    }

    public function testOnlyDisplayNamesAreEncodedInAddresses(): void
    {
        $encoded = EncodedWordEncoder::encodeAddresses(
            '"Dupont, Élodie" <elodie@example.com>, "Smith, J." <j@example.com>, Zoé Noël <zoé@example.com>',
        );

        $this->assertSame(
            '=?UTF-8?B?RHVwb250LCDDiWxvZGll?= <elodie@example.com>, "Smith, J." <j@example.com>, '
                . EncodedWordEncoder::encode('Zoé Noël') . ' <zoé@example.com>',
            $encoded,
        );
    }

    public function testNameAtTheEndAndWhatFollowsTheLastPiece(): void
    {
        $this->assertSame('x@example.com, ' . EncodedWordEncoder::encode('Zoé Noël') . ';', EncodedWordEncoder::encodeAddresses('x@example.com, Zoé Noël;'));
        $this->assertSame(
            EncodedWordEncoder::encode('Équipe') . ': ' . EncodedWordEncoder::encode('Zoé') . ' <z@example.com>;',
            EncodedWordEncoder::encodeAddresses('Équipe: Zoé <z@example.com>;'),
        );
    }

    public function testLongNameIsCutBetweenWords(): void
    {
        preg_match_all('/=\?\S+?\?=/', EncodedWordEncoder::encode('Éloïse Dupont-Martin de la Fontaine'), $words);

        $this->assertSame(['Éloïse Dupont-Martin de la ', 'Fontaine'], array_map(EncodedWordDecoder::decode(...), $words[0]));
    }

    /**
     * Cases found by the stress test: rewriting once must be enough (write∘parse idempotent).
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
            'glued encoded word' => ['To: a=?UTF-8?B?w6k=?=b <a@example.com>'],
            'dot in the name' => ["From: \"Joe Q. Publi\xE3\" <j@example.com>"],
            'unquoted name' => ["From: Manal A\x89ccount <m@example.com>"],
            'quote never closed' => ["From: \"\xECJoe Qbl. Publ"],
            'encoded word followed by a dot' => ['To: Sm, =?unknown-8bit?B?SGVsbG/x?=.'],
            'atom then quoted-string' => ["From:\xFF \"Joe Q. Pu\xD6blic\" <j@example.com>"],
            'ASCII atom then encoded quoted-string' => ["To:Z \"Mary Smith\xBA Personan Account\" <smith@home.example>"],
            'quoted-string glued to the previous one' => ["Cc: \"Giant; \\=?\"Big\\\" Bo\xD8x\" <w@example.net>"],
            'quote never closed, ending with a backslash' => ["Sender: <boss@nil.test>, \"Giant;\xE6\x97\xA5\xE6\x9C\xAC \\"],
            'stray quote after the name' => ["To: \"J\xD3\"\""],
            'name glued to a local part' => ["Cc: \"Joe Q\xAE Public\" .public@exa"],
            'encoded word holding spaces' => ['From: jdoe@=?ISO-8859-1?Q?A Smith <m@x.test>, j@=?ISO-8859-1?Q?Andr=E9?= Pirard <p@v.be>ndr=E9?= P <p@v.be>'],
            'encoded atom then ASCII quoted-string' => ["To: \xE9 \"Doe, J.\" <j@example.com>"],
            'quoted-string then atom' => ["Cc: \"Giant; \\\"Big\\\" Bo\xAFx\" \xEE<s@example.net>"],
            'quoted-string glued to what follows' => ["To: \"Gi\xE9nt\"rtsp://example.com"],
            'unclosed quote after a name' => ["Reply-To: k \"\xE6Mary Smith"],
            'encoded word ending with a space' => ['Subject: =?UTF-8?Q?Ejemplo_pr=C3=A1ctico_de_mensaje_?='],
            'quote glued to a word' => ["From: Pete <p@x>, 19=1\"\r\n s\xF0rc"],
            'vertical tab in a long name' => ["From: Abhishek Agarwal Ramanathan\x82 Kumar\x82\v0"],
        ];
    }

    public function testUnknownCharsetDoesNotFail(): void
    {
        $this->assertSame('abc', EncodedWordDecoder::decode('=?x-nope?Q?abc?='));
        $this->assertSame('é', EncodedWordDecoder::decode('=?iso-8859-1*fr?Q?=E9?='));
    }
}
