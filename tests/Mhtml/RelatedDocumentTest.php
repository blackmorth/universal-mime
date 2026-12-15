<?php

declare(strict_types=1);

namespace UniversalMime\Tests\Mhtml;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UniversalMime\Email\AttachedFile;
use UniversalMime\Exception\ParseException;
use UniversalMime\Mhtml\RelatedDocument;
use UniversalMime\Mhtml\UriReference;
use UniversalMime\Model\Part;
use UniversalMime\UniversalMime;

/**
 * RFC 2557 : les exemples du §9 (tests/fixtures/rfc/rfc2557-*.eml). Les lignes « ; Note »
 * glissées par la RFC entre les headers du §9.3 sont des commentaires du texte, retirés.
 */
final class RelatedDocumentTest extends TestCase
{
    /** Trouvé par le stress test : un conteneur sans partie faisait repartir la recherche de la racine, sans fin. */
    public function testEmptyContainerIsSearchedOnce(): void
    {
        $document = RelatedDocument::from(UniversalMime::parse(
            "Content-Type: multipart/related; boundary=r\r\n\r\n--r\r\nContent-Type: multipart/mixed; boundary=x\r\n\r\nsans partie\r\n"
            . "--r\r\nContent-Location: http://example.com/logo.gif\r\nContent-Type: image/gif\r\n\r\nGIF\r\n--r--\r\n"
        ));

        $this->assertSame('image/gif', $document->resolve('http://example.com/logo.gif')?->contentType()->mime());
    }

    /** §9.2 : URI absolue, page désignée par "start". */
    public function testAbsoluteUri(): void
    {
        $document = $this->document('9.2');

        $this->assertSame('<foo3@foo1@bar.net>', $document->root()->headers->get('Content-ID')?->value);
        $this->assertSame('image/gif', $document->resolve('http://www.ietf.cnri.reston.va.us/images/ietflogo.gif')?->contentType()->mime());
        $this->assertNull($document->resolve('http://www.ietf.cnri.reston.va.us/images/autre.gif'));
    }

    /** §9.3 : la Content-Location du multipart sert de base aux URI relatives. */
    public function testBaseFromOuterContentLocation(): void
    {
        $message = UniversalMime::parse($this->fixture('9.3'));
        $document = RelatedDocument::from($message);

        foreach ([1, 2, 3] as $index) {
            $this->assertSame($message->parts[$index], $document->resolve("images/ietflogo{$index}.gif"));
        }
        $this->assertSame($message->parts[2], $document->resolve('http://www.ietf.cnri.reston.va.us/images/ietflogo2.gif'));
    }

    /** §9.4 : sans base, les deux côtés se résolvent contre "thismessage:/". */
    public function testFallbackBase(): void
    {
        $message = UniversalMime::parse($this->fixture('9.4'));
        $document = RelatedDocument::from($message);

        $this->assertSame($message->parts[1], $document->resolve('ietflogo.gif'));
        $this->assertSame($message->parts[1], $document->resolve('thismessage:/ietflogo.gif'));
        $this->assertNull($document->resolve('http://ailleurs.example/ietflogo.gif'));
    }

    /** §9.4 et §5 (d) : un document obtenu par HTTP prend l'URI de la requête comme base. */
    public function testRetrievalUriAsBase(): void
    {
        $document = RelatedDocument::from(UniversalMime::parse($this->fixture('9.4')), 'http://example.com/pages/index.mht');

        $this->assertNotNull($document->resolve('http://example.com/pages/ietflogo.gif'));
        $this->assertNull($document->resolve('thismessage:/ietflogo.gif'));
    }

    /** §8.3 et §9.5 : "cid:" ne se compare qu'aux Content-ID. */
    public function testCidReference(): void
    {
        $document = $this->document('9.5');

        $this->assertSame('image/gif', $document->resolve('cid:foo4@foo1@bar.net')?->contentType()->mime());
        $this->assertNull($document->resolve('cid:something@else'));
    }

    public function testBuiltDocumentResolvesItsResources(): void
    {
        $html = '<img src="img/logo.png"><img src="https://cdn.example/x.css">';
        $part = RelatedDocument::build($html, [
            'img/logo.png' => new AttachedFile("\x89PNG", 'logo.png', 'image/png'),
            'https://cdn.example/x.css' => new AttachedFile('body{}', 'x.css', 'text/css'),
        ], 'https://site.example/page/');

        $received = UniversalMime::parse("MIME-Version: 1.0\r\n" . UniversalMime::write($part));
        $document = RelatedDocument::from($received);

        $this->assertSame('text/html', $received->contentType()->getParam('type')?->value);
        $this->assertSame($html, $document->root()->textContents());
        $this->assertSame("\x89PNG", $document->resolve('img/logo.png')?->body->contents());
        $this->assertSame("\x89PNG", $document->resolve('https://site.example/page/img/logo.png')?->body->contents());
        $this->assertSame('body{}', $document->resolve('https://cdn.example/x.css')?->body->contents());
        // URI absolues sur chaque partie : la forme que les navigateurs savent ouvrir.
        $this->assertSame('https://site.example/page/img/logo.png', $received->parts[1]->headers->get('Content-Location')?->value);
        $this->assertSame('https://site.example/page/', $received->parts[0]->headers->get('Content-Location')?->value);
    }

    public function testOnlyRelatedIsAccepted(): void
    {
        $this->expectException(ParseException::class);
        RelatedDocument::from(Part::text('x'));
    }

    /**
     * RFC 3986 §5.4.1 et §5.4.2 : exemples normaux et anormaux.
     *
     * @return iterable<string, array{string, string}>
     */
    public static function references(): iterable
    {
        $cases = [
            'g:h' => 'g:h', 'g' => 'http://a/b/c/g', './g' => 'http://a/b/c/g', 'g/' => 'http://a/b/c/g/',
            '/g' => 'http://a/g', '//g' => 'http://g', '?y' => 'http://a/b/c/d;p?y', 'g?y' => 'http://a/b/c/g?y',
            '#s' => 'http://a/b/c/d;p?q#s', 'g#s' => 'http://a/b/c/g#s', ';x' => 'http://a/b/c/;x',
            '' => 'http://a/b/c/d;p?q', '.' => 'http://a/b/c/', './' => 'http://a/b/c/', '..' => 'http://a/b/',
            '../' => 'http://a/b/', '../g' => 'http://a/b/g', '../..' => 'http://a/', '../../' => 'http://a/',
            '../../g' => 'http://a/g', '../../../g' => 'http://a/g', '../../../../g' => 'http://a/g',
            '/./g' => 'http://a/g', '/../g' => 'http://a/g', 'g.' => 'http://a/b/c/g.', '.g' => 'http://a/b/c/.g',
            'g..' => 'http://a/b/c/g..', '..g' => 'http://a/b/c/..g', './../g' => 'http://a/b/g',
            './g/.' => 'http://a/b/c/g/', 'g/./h' => 'http://a/b/c/g/h', 'g/../h' => 'http://a/b/c/h',
            'g;x=1/./y' => 'http://a/b/c/g;x=1/y', 'g;x=1/../y' => 'http://a/b/c/y', 'g?y/./x' => 'http://a/b/c/g?y/./x',
            'g#s/../x' => 'http://a/b/c/g#s/../x', 'http:g' => 'http:g',
        ];
        foreach ($cases as $reference => $expected) {
            yield "«{$reference}»" => [(string) $reference, $expected];
        }
    }

    #[DataProvider('references')]
    public function testReferenceResolution(string $reference, string $expected): void
    {
        $this->assertSame($expected, UriReference::resolve('http://a/b/c/d;p?q', $reference));
    }

    private function document(string $section): RelatedDocument
    {
        return RelatedDocument::from(UniversalMime::parse($this->fixture($section)));
    }

    private function fixture(string $section): string
    {
        return (string) file_get_contents(__DIR__ . "/../fixtures/rfc/rfc2557-{$section}.eml");
    }
}
