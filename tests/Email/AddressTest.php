<?php

declare(strict_types=1);

namespace UniversalMime\Tests\Email;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use UniversalMime\Email\Address;
use UniversalMime\Email\AddressGroup;
use UniversalMime\Email\AddressList;
use UniversalMime\Exception\InvalidAddressException;
use UniversalMime\UniversalMime;

final class AddressTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function headerValues(): iterable
    {
        yield 'adresse seule' => ['bob@example.com', 'bob@example.com'];
        yield 'nom' => ['Bob Martin <bob@example.com>', 'Bob Martin <bob@example.com>'];
        yield 'virgule dans le nom' => ['"Martin, Bob" <bob@example.com>', '"Martin, Bob" <bob@example.com>'];
        yield 'guillemets échappés' => ['"Bob \"le\" Grand" <b@c.d>', '"Bob \"le\" Grand" <b@c.d>'];
        yield 'point non protégé (§4.1)' => ['Joe Q. Public <j@e.com>', '"Joe Q. Public" <j@e.com>'];
        yield 'RFC 5322 A.5 : commentaires' => [
            "Pete(A nice \\) chap) <pete(his account)@silly.test(his host)>",
            'Pete <pete@silly.test>',
        ];
        yield 'RFC 5322 A.1.3 : groupe' => [
            'A Group:Ed Jones <joe@where.test>,john@one.test, John <jdoe@one.test>;',
            'A Group: Ed Jones <joe@where.test>, john@one.test, John <jdoe@one.test>;',
        ];
        yield 'groupe vide, puis une adresse' => ['Undisclosed recipients:;, a@b.c', 'Undisclosed recipients:;, a@b.c'];
        yield 'RFC 5322 A.6.1 : route et entrées vides' => [
            'Mary Smith <@node.test,@n2.test:mary@example.net>, , jdoe@test . example',
            'Mary Smith <mary@example.net>, jdoe@test.example',
        ];
        yield 'partie locale entre guillemets' => ['"a . b"@example.com', '"a . b"@example.com'];
        yield 'domaine littéral' => ['a@[192.0.2.1]', 'a@[192.0.2.1]'];
        yield 'nom imitant un encoded-word' => ['"=?UTF-8?Q?x?=" <a@b.c>', '"=?UTF-8?Q?x?=" <a@b.c>'];
        yield 'liste vide' => [' ', ''];
    }

    #[DataProvider('headerValues')]
    public function testParseAndWrite(string $headerValue, string $expected): void
    {
        $this->assertSame($expected, AddressList::parse($headerValue)->toHeaderValue());
    }

    public function testParsedValues(): void
    {
        $list = AddressList::parse('"Dupont, Élodie" <elodie@example.com>, Équipe: bob@example.com;');

        $this->assertInstanceOf(Address::class, $list->entries[0]);
        $this->assertSame('Dupont, Élodie', $list->entries[0]->name);
        $this->assertSame('elodie', $list->entries[0]->localPart());
        $this->assertSame('example.com', $list->entries[0]->domain());
        $this->assertInstanceOf(AddressGroup::class, $list->entries[1]);
        $this->assertSame('Équipe', $list->entries[1]->name);
        $this->assertSame(
            ['elodie@example.com', 'bob@example.com'],
            array_map(static fn (Address $address): string => $address->email, $list->addresses())
        );
    }

    public function testEncodedNamesKeepAddressesApart(): void
    {
        $name = '=?UTF-8?B?' . base64_encode('"x" <faux@example.com>, É') . '?=';
        $to = UniversalMime::parse("To: {$name} <vrai@example.com>, \"=?UTF-8?Q?Dupont,_=C3=89lodie?=\" <e@x.fr>\r\n\r\n")
            ->headers->get('To')->value ?? '';

        [$first, $second] = AddressList::parse($to)->addresses();
        $this->assertSame(['"x" <faux@example.com>, É', 'vrai@example.com'], [$first->name, $first->email]);
        $this->assertSame(['Dupont, Élodie', 'e@x.fr'], [$second->name, $second->email]);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidValues(): iterable
    {
        foreach ([
            'bob', '@example.com', 'bob@', 'bob@@example.com', 'a b@example.com', 'bob..x@example.com', 'bob@-x.com',
            'bob@example..com', 'Bob <bob@example.com', 'bob@example.com>', '<>', 'Bob <a@b.c> x', 'groupe: a@b.c',
            "bob@example.com\r\nBcc: x@y.z", '"Bob <a@b.c>', 'a@b.c d@e.f', "\xFF@example.com",
            str_repeat('a', 65) . '@example.com',
        ] as $value) {
            yield json_encode($value, JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR) => [$value];
        }
    }

    #[DataProvider('invalidValues')]
    public function testInvalidAddressIsRefused(string $value): void
    {
        $this->expectException(InvalidAddressException::class);
        Address::parse($value);
    }

    public function testLineBreakInNameIsRefused(): void
    {
        $this->expectException(InvalidAddressException::class);
        new Address('a@b.c', "Bob\r\nBcc: x@y.z");
    }

    #[RequiresPhpExtension('intl')]
    public function testInternationalDomainIsWrittenInAscii(): void
    {
        $this->assertSame('a@xn--caf-dma.example', (new Address('a@café.example'))->toWire());
    }
}
