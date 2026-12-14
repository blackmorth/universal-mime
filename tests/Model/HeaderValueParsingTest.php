<?php

declare(strict_types=1);

namespace UniversalMime\Tests\Model;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UniversalMime\Model\ContentDisposition;
use UniversalMime\Model\ContentType;
use UniversalMime\Model\Parameter;

final class HeaderValueParsingTest extends TestCase
{
    #[DataProvider('filenames')]
    public function testFilename(string $value, string $expected): void
    {
        $this->assertSame($expected, ContentDisposition::fromHeaderValue($value)->filename());
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function filenames(): array
    {
        return [
            'la forme étendue gagne en second' => ["attachment; filename=\"e.txt\"; filename*=UTF-8''%C3%A9.txt", 'é.txt'],
            'la forme étendue gagne en premier' => ["attachment; filename*=UTF-8''%C3%A9.txt; filename=\"e.txt\"", 'é.txt'],
            'latin1 converti' => ["attachment; filename*=iso-8859-1''%E9.txt", 'é.txt'],
            'charset inconnu' => ["attachment; filename*=x-nope''a.txt", 'a.txt'],
            'caractère coupé entre segments' => ["attachment; filename*0*=UTF-8''%C3; filename*1*=%A9.txt", 'é.txt'],
            'segments en désordre' => ['attachment; filename*1=b.txt; filename*0="a;"', 'a;b.txt'],
            'segment manquant' => ['attachment; filename*0=a; filename*2=c', 'a'],
            'guillemets et antislash' => ['attachment; filename="a\\\\\\"b.txt"', 'a\\"b.txt'],
            'parenthèses sans guillemets' => ['attachment; filename=photo(1).jpg', 'photo(1).jpg'],
            'commentaire final' => ['attachment; filename=a.txt (a comment)', 'a.txt'],
        ];
    }

    public function testNumericParameterName(): void
    {
        $this->assertSame('1', Parameter::parseParameters(['1*0=x', '2=y'])[0]->name);
    }

    public function testParameterWithInvalidNameIsIgnored(): void
    {
        $type = ContentType::fromHeaderValue('text/plain; bad name=1; =2; charset=utf-8');

        $this->assertSame('text/plain; charset=utf-8', $type->toHeaderValue());
    }

    public function testSuffixFollowsLastPlus(): void
    {
        $type = ContentType::fromHeaderValue('application/a+b+json');

        $this->assertSame('a+b', $type->subtype);
        $this->assertSame('json', $type->suffix);
    }

    #[DataProvider('parameters')]
    public function testParameterIsWrittenAndReadBack(Parameter $parameter, string $expected): void
    {
        $this->assertSame($expected, $parameter->toHeaderString());

        $read = ContentType::fromHeaderValue("text/plain; {$expected}")->getParam($parameter->name);
        $this->assertSame($parameter->value, $read?->value);
        $this->assertSame($parameter->language, $read->language);
    }

    /**
     * @return array<string, array{Parameter, string}>
     */
    public static function parameters(): array
    {
        return [
            'token' => [new Parameter('charset', 'utf-8'), 'charset=utf-8'],
            'vide' => [new Parameter('name', ''), 'name=""'],
            'guillemets' => [new Parameter('name', 'a "b" \;c'), 'name="a \\"b\\" \\\;c"'],
            'non ASCII' => [new Parameter('name', 'é'), "name*=UTF-8''%C3%A9"],
            'langue' => [new Parameter('name', 'a', 'utf-8', 'fr'), "name*=UTF-8'fr'a"],
            'retour à la ligne' => [new Parameter('name', "a\r\nb"), "name*=UTF-8''a%0D%0Ab"],
            'octets sans charset' => [new Parameter('name', "\xE9"), "name*=''%E9"],
        ];
    }
}
