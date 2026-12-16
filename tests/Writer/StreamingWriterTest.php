<?php

declare(strict_types=1);

namespace UniversalMime\Tests\Writer;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UniversalMime\Email\AttachedFile;
use UniversalMime\Email\Email;
use UniversalMime\Email\StreamedFile;
use UniversalMime\Encoding\Transfer\Base64Encoder;
use UniversalMime\UniversalMime;

final class StreamingWriterTest extends TestCase
{
    private string $path = '';

    protected function tearDown(): void
    {
        @unlink($this->path);
    }

    /**
     * Autour de la taille d'un bloc (57 × 1140 octets) : le base64 doit être celui d'un seul appel.
     *
     * @return iterable<string, array{int<0, max>}>
     */
    public static function sizes(): iterable
    {
        yield 'vide' => [0];
        yield 'petit' => [100];
        yield 'un bloc' => [57 * 1140];
        yield 'un bloc et un octet' => [57 * 1140 + 1];
        yield 'trois blocs et demi' => [57 * 1140 * 3 + 500];
    }

    /** @param int<0, max> $size */
    #[DataProvider('sizes')]
    public function testStreamedAttachmentIsWrittenLikeInMemory(int $size): void
    {
        $contents = $size > 0 ? random_bytes($size) : '';
        $this->path = tempnam(sys_get_temp_dir(), 'um') ?: throw new \RuntimeException('tempnam');
        file_put_contents($this->path, $contents);
        $email = (new Email())->from('a@example.com')->to('b@example.com')->subject('s')->text('Bonjour é')
            ->attach(new StreamedFile($this->path, 'data.bin', 'application/octet-stream'));

        $message = UniversalMime::parse(implode('', iterator_to_array(UniversalMime::writeChunks($email->toMessage()), false)));

        $this->assertSame('Bonjour é', $message->parts[0]->textContents());
        $this->assertSame($contents, $message->parts[1]->body->contents());
        $this->assertSame('data.bin', $message->parts[1]->headers->contentDisposition()?->filename());
        $this->assertStringContainsString((new Base64Encoder())->encode($contents), implode('', iterator_to_array(UniversalMime::writeChunks($email->toMessage()), false)));
    }

    public function testWithoutStreamedFileItIsWrittenInOneChunk(): void
    {
        $message = (new Email())->from('a@example.com')->to('b@example.com')->text('x')
            ->attach(new AttachedFile('abc', 'a.txt'))->date(new \DateTimeImmutable('2026-01-01'))->messageId('m@example.com')->toMessage();

        $chunks = iterator_to_array(UniversalMime::writeChunks($message), false);

        $this->assertCount(1, $chunks);
        $this->assertSame('abc', UniversalMime::parse($chunks[0])->parts[1]->body->contents());
    }

    public function testEmbeddedStreamedImage(): void
    {
        $this->path = tempnam(sys_get_temp_dir(), 'um') ?: throw new \RuntimeException('tempnam');
        file_put_contents($this->path, "\x89PNG\r\n\x1a\n" . random_bytes(2000));
        $email = (new Email())->from('a@example.com')->to('b@example.com')
            ->html('<img src="cid:logo.png">')->embed(new StreamedFile($this->path, 'logo.png'));

        $message = UniversalMime::parse(implode('', iterator_to_array(UniversalMime::writeChunks($email->toMessage()), false)));
        $this->assertSame('multipart/related', $message->contentType()->mime());
        $this->assertSame('image/png', $message->parts[1]->contentType()->mime());
        $this->assertSame((string) file_get_contents($this->path), $message->parts[1]->body->contents());
    }
}
