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
 * Écrit un email morceau par morceau : une partie lue depuis un fichier (StreamedFile) est
 * encodée en base64 par blocs, sans être chargée en entier. Le reste s'écrit comme MessageWriter.
 */
#[RFC([['2045', 'Base64 (section 6.8)'], ['2046', 'Multipart (section 5.1.1)']])]
final class StreamingWriter
{
    /** Multiple de 57 octets : chaque bloc donne des lignes base64 complètes de 76 caractères. */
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
     * @return iterable<string> mis bout à bout, le même message que MessageWriter::write(),
     *                          à la boundary près
     */
    public function write(Message $message): iterable
    {
        // Un message SIP ou HTTP annonce sa longueur avant le corps : il s'écrit d'un bloc.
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
        // Une ligne base64 ne commence jamais par "-" : seules les parties écrites en texte comptent.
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

    /** Une partie lue depuis un fichier et encodée en base64, ou un multipart qui en contient. */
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
     * Base64Encoder appliqué bloc par bloc : même résultat qu'en une fois.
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
