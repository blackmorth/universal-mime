<?php

declare(strict_types=1);

namespace UniversalMime\Writer;

use UniversalMime\Attributes\RFC;
use UniversalMime\Encoding\Transfer\Base64Encoder;
use UniversalMime\Model\BoundaryGenerator;
use UniversalMime\Model\ContentType;
use UniversalMime\Model\HeaderBag;
use UniversalMime\Model\Message;
use UniversalMime\Model\Part;
use UniversalMime\Parser\Stream\ResourceStream;
use UniversalMime\Parser\Stream\StreamInterface;

/**
 * Writes an email piece by piece: a part read from a file (StreamedFile) is
 * base64-encoded in blocks, without being loaded whole. The rest is written like MessageWriter.
 */
#[RFC([['2045', 'Base64 (section 6.8)'], ['2046', 'Multipart (section 5.1.1)']])]
final class StreamingWriter
{
    /** Multiple of 57 octets: each block gives complete 76-character base64 lines. */
    private const BLOCK = 57 * 1140;

    private readonly Base64Encoder $base64;

    public function __construct(
        private readonly MessageWriter $messageWriter,
        private readonly MultipartWriter $multipartWriter,
        private readonly HeaderWriter $headerWriter,
    ) {
        $this->base64 = new Base64Encoder();
    }

    /**
     * @return iterable<string> joined end to end, the same message as MessageWriter::write(),
     *                          up to the boundary
     */
    public function write(Message $message): iterable
    {
        // A SIP or HTTP message announces its length before the body: it is written in one block.
        if ($message->startLine !== null || !$this->streams($message->content())) {
            yield $this->messageWriter->write($message);

            return;
        }
        [$headers, $body] = $this->entity($message->headers, $message->content());
        yield $this->headerWriter->write($this->messageWriter->withMimeVersion($headers), true) . "\r\n";
        yield from $body;
    }

    /**
     * @return array{HeaderBag, iterable<string>}
     */
    private function entity(HeaderBag $headers, Part $content): array
    {
        if ($content->children === []) {
            return [$headers, $this->base64($content->body->stream)];
        }
        $written = [];
        foreach ($content->children as $part) {
            $written[] = $this->streams($part) ? $part : $this->multipartWriter->writePart($part, true);
        }
        $texts = array_filter($written, is_string(...));
        // A base64 line never starts with "-": only the parts written as text count.
        do {
            $boundary = BoundaryGenerator::generate();
        } while (!$this->multipartWriter->isUsable($boundary, $texts));
        $type = $headers->contentType() ?? new ContentType('multipart', 'mixed');

        return [$headers->with('Content-Type', $type->withParam('boundary', $boundary)->toHeaderValue()), $this->parts($boundary, $written)];
    }

    /**
     * @param list<string|Part> $written
     * @return iterable<string>
     */
    private function parts(string $boundary, array $written): iterable
    {
        foreach ($written as $part) {
            yield "--{$boundary}\r\n";
            if (\is_string($part)) {
                yield $part;
            } else {
                [$headers, $body] = $this->entity($part->headers, $part);
                yield $this->headerWriter->write($headers, true) . "\r\n";
                yield from $body;
            }
            yield "\r\n";
        }
        yield "--{$boundary}--\r\n";
    }

    /** A part read from a file and base64-encoded, or a multipart that holds one. */
    private function streams(Part $part): bool
    {
        if ($part->raw !== null) {
            return false;
        }
        if ($part->children !== []) {
            return array_filter($part->children, $this->streams(...)) !== [];
        }

        return $part->body->stream instanceof ResourceStream
            && strtolower(trim($part->headers->get('Content-Transfer-Encoding')->value ?? '')) === 'base64';
    }

    /**
     * Base64Encoder applied block by block: same result as in one go.
     *
     * @return iterable<string>
     */
    private function base64(StreamInterface $stream): iterable
    {
        $stream->rewind();
        $pending = '';
        $separator = '';
        while (($read = $stream->read(self::BLOCK)) !== null) {
            $pending .= $read;
            while (\strlen($pending) >= self::BLOCK) {
                yield $separator . $this->base64->encode(substr($pending, 0, self::BLOCK));
                $pending = substr($pending, self::BLOCK);
                $separator = "\r\n";
            }
            if ($read === '' && $stream->eof()) {
                break;
            }
        }
        if ($pending !== '') {
            yield $separator . $this->base64->encode($pending);
        }
    }
}
