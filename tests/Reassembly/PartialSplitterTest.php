<?php

declare(strict_types=1);

namespace UniversalMime\Tests\Reassembly;

use PHPUnit\Framework\TestCase;
use UniversalMime\Email\AttachedFile;
use UniversalMime\Email\Email;
use UniversalMime\Exception\WriteException;
use UniversalMime\Model\Message;
use UniversalMime\Reassembly\PartialReassembler;
use UniversalMime\Reassembly\PartialSplitter;
use UniversalMime\UniversalMime;

/** RFC 2046 §5.2.2 : découpage d'un gros email en message/partial. */
final class PartialSplitterTest extends TestCase
{
    public function testFragmentsReassembleIntoTheOriginal(): void
    {
        $original = $this->bigEmail();

        $fragments = (new PartialSplitter())->split($original, 4000);

        $this->assertGreaterThan(2, \count($fragments));
        $reassembler = new PartialReassembler();
        $whole = null;
        foreach (array_reverse($fragments) as $fragment) {
            $whole = $reassembler->add(UniversalMime::parse(UniversalMime::write($fragment)));
        }
        $this->assertNotNull($whole);
        $this->assertSame('Rapport', $whole->headers->get('Subject')?->value);
        $this->assertSame($original->parts[1]->body->contents(), $whole->parts[1]->body->contents());
        $this->assertSame('rapport.bin', $whole->parts[1]->headers->contentDisposition()?->filename());
    }

    public function testFragmentHeadersFollowSection5221(): void
    {
        $fragments = (new PartialSplitter())->split($this->bigEmail(), 4000, 'lot@example.com');
        $first = $fragments[0]->headers;
        $type = $fragments[1]->contentType();

        $this->assertSame('a@example.com', $first->get('From')?->value);
        $this->assertSame('Rapport (part 1 of ' . \count($fragments) . ')', $first->get('Subject')?->value);
        $this->assertSame('<1.lot@example.com>', $first->get('Message-ID')?->value);
        $this->assertCount(1, $first->all('Content-Type'));
        $this->assertSame('message/partial', $type->mime());
        $this->assertSame(['lot@example.com', '2', (string) \count($fragments)], [
            $type->getParam('id')?->value, $type->getParam('number')?->value, $type->getParam('total')?->value,
        ]);
        foreach ($fragments as $fragment) {
            $this->assertLessThanOrEqual(4000, \strlen((string) $fragment->body?->contents()));
            $this->assertStringEndsWith("\r\n", (string) $fragment->body?->contents());
        }
    }

    public function testSmallMessageIsLeftWhole(): void
    {
        $message = (new Email())->from('a@example.com')->to('b@example.com')->subject('s')->text('court')->toMessage();

        $this->assertSame([$message], (new PartialSplitter())->split($message));
    }

    public function testEightBitContentIsRefused(): void
    {
        $message = UniversalMime::parse("From: a@example.com\r\nContent-Type: text/plain; charset=utf-8\r\n"
            . "Content-Transfer-Encoding: 8bit\r\n\r\n" . str_repeat("Été\r\n", 2000));

        $this->expectException(WriteException::class);
        (new PartialSplitter())->split($message, 1000);
    }

    public function testHttpMessageIsRefused(): void
    {
        $this->expectException(WriteException::class);
        (new PartialSplitter())->split(UniversalMime::parse("GET / HTTP/1.1\r\nHost: a\r\n\r\n"));
    }

    private function bigEmail(): Message
    {
        return (new Email())->from('a@example.com')->to('b@example.com')->subject('Rapport')
            ->text('Voir la pièce jointe.')
            ->attach(new AttachedFile(random_bytes(12000), 'rapport.bin', 'application/octet-stream'))
            ->toMessage();
    }
}
