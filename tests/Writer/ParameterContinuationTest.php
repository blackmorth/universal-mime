<?php

declare(strict_types=1);

namespace UniversalMime\Tests\Writer;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UniversalMime\Email\AttachedFile;
use UniversalMime\Email\Email;
use UniversalMime\Model\Parameter;
use UniversalMime\UniversalMime;

/**
 * RFC 2231 §3 : une valeur de paramètre trop longue pour être pliée part en segments.
 */
final class ParameterContinuationTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function longFilenames(): iterable
    {
        yield 'ASCII' => [str_repeat('rapport-trimestriel-', 6) . 'final.pdf'];
        yield 'UTF-8' => [str_repeat('Été à Noël — résumé ', 5) . '.txt'];
        yield 'guillemets et barre oblique inverse' => [str_repeat('a"b\\c', 20) . '.txt'];
    }

    #[DataProvider('longFilenames')]
    public function testLongFilenameIsSegmentedAndReadBack(string $filename): void
    {
        $raw = UniversalMime::write((new Email())->from('a@example.com')->to('b@example.com')->subject('s')
            ->attach(new AttachedFile('x', $filename, 'application/octet-stream'))->toMessage());

        foreach (explode("\r\n", substr($raw, 0, (int) strpos($raw, "\r\n\r\n--"))) as $line) {
            $this->assertLessThanOrEqual(78, \strlen($line), $line);
        }
        $this->assertStringContainsString('filename*0', $raw);
        $this->assertSame($filename, UniversalMime::parse($raw)->parts[0]->headers->contentDisposition()?->filename());
    }

    public function testShortValueStaysWhole(): void
    {
        $this->assertSame('name=court', (new Parameter('name', 'court'))->toHeaderString(true));
    }

    /** RFC 2231 §4 : seul le premier segment porte le charset et la langue. */
    public function testOnlyFirstExtendedSegmentCarriesCharset(): void
    {
        $header = (new Parameter('title', str_repeat('é', 40), language: 'fr'))->toHeaderString(true);

        $this->assertMatchesRegularExpression("/^title\\*0\\*=UTF-8'fr'(%C3%A9)+; title\\*1\\*=(%C3%A9)+(; title\\*\\d\\*=(%C3%A9)+)+$/", $header);
    }

    public function testBoundaryIsNeverSegmented(): void
    {
        $boundary = str_repeat('b', 70);

        $this->assertSame("boundary={$boundary}", (new Parameter('boundary', $boundary))->toHeaderString(true));
    }

    /** RFC 8187 §3.2 : pas de continuation dans un header HTTP. */
    public function testHttpKeepsOneParameter(): void
    {
        $filename = str_repeat('long-', 30) . 'nom.bin';
        $raw = "HTTP/1.1 200 OK\r\nContent-Disposition: attachment; filename=\"{$filename}\"\r\nContent-Length: 0\r\n\r\n";

        $this->assertSame($raw, UniversalMime::write(UniversalMime::parse($raw)));
    }
}
