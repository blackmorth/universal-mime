<?php

declare(strict_types=1);

namespace UniversalMime\Tests\Text;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UniversalMime\Email\Email;
use UniversalMime\Model\Part;
use UniversalMime\Text\FlowedText;
use UniversalMime\UniversalMime;

final class FlowedTextTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, bool}>
     */
    public static function flowedTexts(): iterable
    {
        yield 'lignes souples recollées' => ["Un long \r\nparagraphe.\r\nFin.", "Un long paragraphe.\r\nFin.", false];
        yield 'DelSp=yes (§4.2)' => ["Un mot cou \r\npé  \r\nen deux.", "Un mot coupé en deux.", true];
        yield 'citations (§4.5)' => [">> deux \r\n>> niveaux\r\n> un", ">> deux niveaux\r\n> un", false];
        yield 'changement de profondeur : coupure ferme (§4.5)' => ["> cité \r\nnon cité", "> cité \r\nnon cité", false];
        yield 'séparateur de signature (§4.3)' => ["Merci \r\n-- \r\nJean", "Merci -- \r\nJean", false];
        yield 'bourrage retiré (§4.4)' => [" From ici\r\n  deux espaces", "From ici\r\n deux espaces", false];
        yield 'paragraphe vide conservé' => ["a\r\n\r\nb", "a\r\n\r\nb", false];
    }

    #[DataProvider('flowedTexts')]
    public function testUnflow(string $flowed, string $expected, bool $deleteSpace): void
    {
        $this->assertSame($expected, FlowedText::unflow($flowed, $deleteSpace));
    }

    public function testFlowKeepsLinesWithinWidthAndRoundTrips(): void
    {
        $text = str_repeat('Le texte coulant se recolle à la lecture. ', 8) . "fin\n\nSecond paragraphe\n-- \nSignature";

        $flowed = FlowedText::flow($text, 40);

        foreach (explode("\r\n", $flowed) as $line) {
            $this->assertLessThanOrEqual(41, mb_strlen($line), $line);
        }
        $this->assertSame(str_replace("\n", "\r\n", $text), FlowedText::unflow($flowed));
    }

    public function testFlowStuffsAndTrimsHardBreaks(): void
    {
        $this->assertSame(" From moi\r\n > pas une citation\r\nfin", FlowedText::flow("From moi  \n> pas une citation\nfin"));
    }

    public function testLongWordIsNeverCut(): void
    {
        $word = str_repeat('x', 100);

        $this->assertSame("a \r\n{$word} \r\nb", FlowedText::flow("a {$word} b", 20));
    }

    public function testFlowedEmailSurvivesTransport(): void
    {
        $text = str_repeat('Paragraphe accentué, assez long pour être coupé. ', 6) . "fin\nDeuxième ligne";
        $message = (new Email())->from('a@example.com')->to('b@example.com')->subject('s')->text($text, flowed: true)->toMessage();

        $received = UniversalMime::parse(UniversalMime::write($message));

        $this->assertSame('flowed', $received->contentType()->getParam('format')?->value);
        $this->assertSame(str_replace("\n", "\r\n", $text), $received->readableText());
        $this->assertStringContainsString("\r\n", $received->textContents());
    }

    public function testReadableTextLeavesFixedTextAlone(): void
    {
        $this->assertSame("ligne \r\nsuivante", Part::text("ligne \nsuivante")->readableText());
        $this->assertSame('<p>a</p>', Part::text('<p>a</p>', 'html', flowed: true)->readableText());
    }
}
