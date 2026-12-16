<?php

declare(strict_types=1);

namespace UniversalMime\Tests\Email;

use PHPUnit\Framework\TestCase;
use UniversalMime\Email\Address;
use UniversalMime\Email\AttachedFile;
use UniversalMime\Email\Email;
use UniversalMime\Email\Priority;
use UniversalMime\Exception\WriteException;
use UniversalMime\Model\Message;
use UniversalMime\Model\Part;
use UniversalMime\UniversalMime;

final class EmailTest extends TestCase
{
    public function testHeaders(): void
    {
        $raw = UniversalMime::write(
            $this->email()
                ->from('"Dupont, Élodie" <elodie@example.com>')
                ->cc('carl@example.com')
                ->bcc('secret@example.com')
                ->replyTo('contact@example.com')
                ->subject('Été')
                ->date(new \DateTimeImmutable('2026-12-14 10:00:00 +0100'))
                ->messageId('abc@example.com')
                ->header('Auto-Submitted', 'auto-generated')
                ->toMessage(),
        );

        $this->assertStringStartsWith(
            "Date: Mon, 14 Dec 2026 10:00:00 +0100\r\nMessage-ID: <abc@example.com>\r\nFrom: =?UTF-8?B?",
            $raw,
        );
        $this->assertStringNotContainsStringIgnoringCase('bcc', $raw);
        $this->assertStringNotContainsString('secret', $raw);

        $headers = UniversalMime::parse($raw)->headers;
        $this->assertSame('"Dupont, Élodie" <elodie@example.com>', $headers->get('From')?->value);
        $this->assertSame('Été', $headers->get('Subject')?->value);
        $this->assertSame('auto-generated', $headers->get('Auto-Submitted')?->value);
        $this->assertSame('1.0', $headers->get('MIME-Version')?->value);
    }

    public function testEnvelope(): void
    {
        $email = $this->email()->cc('BOB@example.com', 'bob@EXAMPLE.com')->bcc('Équipe: carl@example.com;');

        $this->assertSame('alice@example.com', $email->envelopeSender()->email);
        $this->assertSame(
            ['bob@example.com', 'BOB@example.com', 'carl@example.com'],
            array_map(static fn(Address $address): string => $address->email, $email->recipients()),
        );
    }

    public function testEachMessageHasItsOwnIdentifier(): void
    {
        $email = $this->email();
        $first = $email->toMessage()->headers->get('Message-ID')->value ?? '';

        $this->assertMatchesRegularExpression('/^<[0-9a-f]{32}@example\.com>$/', $first);
        $this->assertNotSame($first, $email->toMessage()->headers->get('Message-ID')?->value);
    }

    public function testImmutable(): void
    {
        $email = $this->email();
        $email->to('other@example.com')->attach(new AttachedFile('x', 'x.txt'));

        $this->assertCount(1, $email->recipients());
        $this->assertSame([], $email->toMessage()->parts);
    }

    public function testAnsweringKeepsTheThread(): void
    {
        $original = UniversalMime::parse("Message-ID: <2@x>\r\nReferences: <0@x> <1@x>\r\n\r\n");
        $headers = $this->email()->answering($original)->toMessage()->headers;

        $this->assertSame('<2@x>', $headers->get('In-Reply-To')?->value);
        $this->assertSame('<0@x> <1@x> <2@x>', $headers->get('References')?->value);

        $original = UniversalMime::parse("Message-ID: <2@x>\r\nIn-Reply-To: <1@x>\r\n\r\n");
        $headers = $this->email()->answering($original)->toMessage()->headers;
        $this->assertSame('<1@x> <2@x>', $headers->get('References')?->value);
    }

    public function testStructure(): void
    {
        $this->assertSame('text/plain', $this->structure($this->email()));
        $this->assertSame('text/html', $this->structure($this->email()->html('a')));
        $this->assertSame('multipart/alternative(text/plain,text/html)', $this->structure($this->email()->text('a')->html('a')));
        $this->assertSame(
            'multipart/mixed(application/pdf)',
            $this->structure($this->email()->attach(new AttachedFile('x', 'a.pdf'))),
        );
        $this->assertSame(
            'multipart/mixed(multipart/alternative(text/plain,multipart/related(text/html,image/png)),application/pdf)',
            $this->structure(
                $this->email()->text('a')->html('a')
                    ->embed(new AttachedFile('x', 'a.png'))
                    ->attach(new AttachedFile('x', 'a.pdf')),
            ),
        );
        $this->assertSame(
            'multipart/mixed(text/plain,image/png)',
            $this->structure($this->email()->text('a')->embed(new AttachedFile('x', 'a.png'))),
        );
    }

    public function testEmbeddedImagesAreLinkedToTheHtml(): void
    {
        $message = $this->send(
            $this->email()
                ->html('<img src="cid:a.png"><img src=\'cid:mon%20logo.png\'><img src="cid:mon logo.png"><a href="cid:a.png.jpg">')
                ->embed(new AttachedFile('1', 'a.png'))
                ->embed(new AttachedFile('2', 'mon logo.png')),
        );

        $this->assertSame('text/html', $message->contentType()->getParam('type')?->value);
        [$html, $first, $second] = $message->parts;
        $firstId = trim($first->headers->get('Content-ID')->value ?? '', '<>');
        $secondId = trim($second->headers->get('Content-ID')->value ?? '', '<>');
        $this->assertSame(
            "<img src=\"cid:{$firstId}\"><img src='cid:{$secondId}'><img src=\"cid:{$secondId}\"><a href=\"cid:a.png.jpg\">",
            $html->textContents(),
        );
        $this->assertSame('inline', $first->headers->contentDisposition()?->type());
    }

    public function testFileFromPath(): void
    {
        $file = AttachedFile::fromPath(__FILE__, 'données.csv');

        $this->assertSame('text/csv; charset=utf-8', $file->mediaType);
        $this->assertSame(file_get_contents(__FILE__), $file->contents);
        $this->assertSame('EmailTest.php', AttachedFile::fromPath(__FILE__)->name);

        $part = $this->send($this->email()->attach($file))->parts[0];
        $this->assertSame('données.csv', $part->headers->contentDisposition()?->filename());
        $this->assertSame($file->contents, $part->body->contents());
    }

    public function testUrlIsNotAFile(): void
    {
        $this->expectException(\RuntimeException::class);
        AttachedFile::fromPath('file://' . __FILE__);
    }

    public function testMediaTypeFromContents(): void
    {
        $this->assertSame('application/octet-stream', (new AttachedFile('', 'x'))->mediaType);
        $this->assertSame('text/plain', (new AttachedFile("\xE9", 'x.txt'))->mediaType);
        if (\extension_loaded('fileinfo')) {
            $this->assertSame('application/pdf', (new AttachedFile("%PDF-1.4\n", 'no extension'))->mediaType);
        }
    }

    public function testAttachedEmailIsNotEncoded(): void
    {
        $part = $this->send($this->email()->attach(new AttachedFile("Subject: x\r\n\r\nÉté", 'a.eml')))->parts[0];

        $this->assertSame('8bit', $part->headers->get('Content-Transfer-Encoding')?->value);
        $forwarded = UniversalMime::open($part);
        $this->assertInstanceOf(Message::class, $forwarded);
        $this->assertSame('x', $forwarded->headers->get('Subject')?->value);
    }

    public function testMissingSender(): void
    {
        $this->expectException(WriteException::class);
        (new Email())->to('bob@example.com')->toMessage();
    }

    public function testMissingRecipient(): void
    {
        $this->expectException(WriteException::class);
        (new Email())->from('alice@example.com')->toMessage();
    }

    public function testSeveralAuthorsNeedASender(): void
    {
        $email = $this->email()->from('a@example.com', 'b@example.com');
        $this->assertSame('b@example.com', $email->sender('b@example.com')->toMessage()->headers->get('Sender')?->value);

        $this->expectException(WriteException::class);
        $email->toMessage();
    }

    public function testBccCannotLeakThroughHeader(): void
    {
        $this->expectException(WriteException::class);
        $this->email()->header('BCC', 'secret@example.com');
    }

    public function testLineBreakInSubjectIsRefused(): void
    {
        $this->expectException(WriteException::class);
        UniversalMime::write($this->email()->subject("a\r\nBcc: x@y.z")->toMessage());
    }

    private function email(): Email
    {
        return (new Email())->from('alice@example.com')->to('bob@example.com');
    }

    private function send(Email $email): Message
    {
        return UniversalMime::parse(UniversalMime::write($email->toMessage()));
    }

    private function structure(Email $email): string
    {
        return $this->describe($this->send($email)->content());
    }

    private function describe(Part $part): string
    {
        $mime = $part->contentType()->mime();

        return $part->children === []
            ? $mime
            : $mime . '(' . implode(',', array_map($this->describe(...), $part->children)) . ')';
    }

    public function testPriorityAndReturnPath(): void
    {
        $email = (new Email())->from('a@example.com')->to('b@example.com')
            ->priority(Priority::High)->returnPath('bounces@example.com');
        $message = $email->toMessage();

        $this->assertSame('2 (High)', $message->headers->get('X-Priority')?->value);
        $this->assertSame('high', $message->headers->get('Importance')?->value);
        $this->assertFalse($message->headers->has('Return-Path'));
        $this->assertSame('bounces@example.com', $email->envelopeSender()->email);
    }
}
