<?php

declare(strict_types=1);

namespace UniversalMime\Tests\Email;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UniversalMime\Email\Email;
use UniversalMime\Email\MultilingualMessage;
use UniversalMime\Email\Translation;
use UniversalMime\Email\TranslationType;
use UniversalMime\Exception\ParseException;
use UniversalMime\Exception\WriteException;
use UniversalMime\Model\Body;
use UniversalMime\Model\Part;
use UniversalMime\UniversalMime;

/** RFC 8255 : les exemples du §8 (tests/fixtures/rfc/rfc8255-*.eml). */
final class MultilingualMessageTest extends TestCase
{
    /**
     * @return iterable<string, array{string, list<string>, non-empty-string}>
     */
    public static function selections(): iterable
    {
        yield '8.1 espagnol' => ['8.1', ['es'], 'Hola, el contenido'];
        yield '8.1 « en » trouve en-GB' => ['8.1', ['en'], 'Hello, this message'];
        yield '8.1 en-GB-oed raccourci en en-GB' => ['8.1', ['en-GB-oed'], 'Hello, this message'];
        yield '8.1 langue absente : première traduction' => ['8.1', ['de'], 'Hello, this message'];
        yield '8.1 seconde préférence, raccourcie (RFC 4647 §3.4)' => ['8.1', ['de', 'es-MX'], 'Hola, el contenido'];
        yield '8.2 es-ES' => ['8.2', ['es-ES'], 'Hola, el contenido'];
    }

    /**
     * @param list<string> $preferred
     * @param non-empty-string $start
     */
    #[DataProvider('selections')]
    public function testSelection(string $section, array $preferred, string $start): void
    {
        $chosen = MultilingualMessage::from(UniversalMime::parse($this->fixture($section)))->bestFor($preferred);

        $this->assertStringStartsWith($start, $chosen->textContents());
    }

    /** §4 : sans langue commune, la partie sans langue (zxx) plutôt que la première traduction. */
    public function testLanguageIndependentPartAsFallback(): void
    {
        $chosen = MultilingualMessage::from(UniversalMime::parse($this->fixture('8.2')))->bestFor(['ja']);

        $this->assertSame('image/png', $chosen->contentType()->mime());
    }

    public function testLanguagesAndPreface(): void
    {
        $message = MultilingualMessage::from(UniversalMime::parse($this->fixture('8.2')));

        $this->assertSame(['en', 'es-es'], $message->languages());
        $this->assertStringContainsString('multiple languages', $message->preface->textContents());
    }

    /** §8.3 : chaque traduction est un multipart/alternative ; le sujet est traduit. */
    public function testComplexMessage(): void
    {
        $chosen = MultilingualMessage::from(UniversalMime::parse($this->fixture('8.3')))->bestFor(['es']);

        $this->assertSame('multipart/alternative', $chosen->contentType()->mime());
        $this->assertStringContainsString('espa', (string) $chosen->headers->get('Subject')?->value);
    }

    public function testBuiltMessageIsReadBack(): void
    {
        $content = MultilingualMessage::build(
            "Ce message est en plusieurs langues.\nThis message is in several languages.",
            new Translation('fr', 'Réunion décalée', Part::text('La réunion passe à 15 h.'), TranslationType::Original),
            new Translation('en', 'Meeting moved', Part::text('The meeting moves to 3 pm.'), TranslationType::Automated),
            new Translation('zxx', 'Réunion / Meeting', Part::text('15:00')),
        );
        $email = (new Email())->from('a@example.com')->to('b@example.com')->subject('Réunion / Meeting')->toMessage();
        $message = MultilingualMessage::from(UniversalMime::parse(UniversalMime::write($email->withReplacedContent($content))));

        $this->assertSame(['fr', 'en'], $message->languages());
        $this->assertStringContainsString('plusieurs langues', $message->preface->textContents());
        $english = $message->bestFor(['en']);
        $this->assertSame('Meeting moved', $english->headers->get('Subject')?->value);
        $this->assertSame('The meeting moves to 3 pm.', $english->textContents());
        $this->assertSame('La réunion passe à 15 h.', $message->bestFor(['en', 'fr'], avoidMachineTranslation: true)->textContents());
        $this->assertSame('15:00', $message->bestFor(['ja'])->textContents());
    }

    /** RFC 8255 §3.3 : la partie sans langue est unique et vient en dernier. */
    public function testLanguageIndependentPartMustBeLast(): void
    {
        $this->expectException(WriteException::class);
        MultilingualMessage::build('p', new Translation('zxx', 's', Part::text('x')), new Translation('fr', 's', Part::text('x')));
    }

    /** Trouvé par le stress test : une étiquette numérique ne doit pas devenir un entier. */
    public function testNumericLanguageTag(): void
    {
        $raw = "Content-Type: multipart/multilingual; boundary=b\r\n\r\n--b\r\nContent-Type: text/plain\r\n\r\npréface\r\n"
            . "--b\r\nContent-Type: message/rfc822\r\nContent-Language: 123\r\n\r\nSubject: s\r\n\r\nchiffres\r\n--b--\r\n";
        $message = MultilingualMessage::from(UniversalMime::parse($raw));

        $this->assertSame(['123'], $message->languages());
        $this->assertSame('chiffres', $message->bestFor(['123-x', 'fr'])->textContents());
    }

    public function testMachineTranslationCanBeAvoided(): void
    {
        $raw = "Content-Type: multipart/multilingual; boundary=b\r\n\r\n--b\r\nContent-Type: text/plain\r\n\r\npréface\r\n"
            . "--b\r\nContent-Type: message/rfc822\r\nContent-Language: fr\r\nContent-Translation-Type: automated\r\n\r\nSubject: s\r\n\r\nfrançais\r\n"
            . "--b\r\nContent-Type: message/rfc822\r\nContent-Language: en\r\nContent-Translation-Type: original\r\n\r\nSubject: s\r\n\r\nenglish\r\n--b--\r\n";
        $message = MultilingualMessage::from(UniversalMime::parse($raw));

        $this->assertSame('français', $message->bestFor(['fr', 'en'])->textContents());
        $this->assertSame('english', $message->bestFor(['fr', 'en'], avoidMachineTranslation: true)->textContents());
    }

    public function testLanguagePartWithoutLanguageIsRefused(): void
    {
        $this->expectException(ParseException::class);
        MultilingualMessage::from(new Part(
            UniversalMime::parse("Content-Type: multipart/multilingual; boundary=b\r\n\r\n")->content()->headers,
            Body::fromString(''),
            [Part::text('préface'), Part::text('sans langue')]
        ));
    }


    private function fixture(string $section): string
    {
        return (string) file_get_contents(__DIR__ . "/../fixtures/rfc/rfc8255-{$section}.eml");
    }
}
