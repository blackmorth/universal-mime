<?php

declare(strict_types=1);

namespace UniversalMime\Parser;

use UniversalMime\Attributes\RFC;
use UniversalMime\Encoding\EncodingLayers;
use UniversalMime\Encoding\Transfer\TransferDecoderProvider;
use UniversalMime\Model\Body;
use UniversalMime\Model\ContentType;
use UniversalMime\Model\HeaderBag;
use UniversalMime\Model\Part;
use UniversalMime\Parser\Stream\MemoryStream;
use UniversalMime\Parser\Stream\MultipartStream;
use UniversalMime\Parser\Stream\StreamInterface;
use UniversalMime\Parser\Stream\StreamReader;
use UniversalMime\Wire\Header\RawHeaderBlock;
use UniversalMime\Wire\Header\RawHeaderLine;
use UniversalMime\Wire\Message\RawMessage;

/**
 * MIME / Multipart parser (RFC 2045/2046)
 */
#[RFC([
    ['2045', 'MIME Message Format'],
    ['2046', 'Media Types, Multipart']
])]
final class MimeParser
{
    /**
     * Each level copies the body into memory: without a limit, a small booby-trapped message
     * would cost a great deal. Beyond it, the part keeps its raw body and has no children.
     */
    private const MAX_DEPTH = 32;

    public function __construct(
        private readonly HeaderParserInterface $headerParser,
        private readonly TransferDecoderProvider $decoderProvider
    ) {
    }

    /**
     * @return Part[]
     */
    public function parse(ContentType $contentType, StreamInterface $stream): array
    {
        $boundary = $contentType->isMultipart() ? $contentType->boundary() : null;

        if ($boundary === null) {
            return [
                new Part(
                    headers: new HeaderBag([]),
                    body: new Body($stream)
                )
            ];
        }

        return $this->parseMultipart($contentType, $boundary, $stream, 1);
    }

    /**
     * Reads a single MIME entity, headers then body, up to the end of the stream.
     */
    public function parseEntity(StreamInterface $stream): Part
    {
        $headers = new RawHeaderBlock();
        while (!$headers->isComplete() && ($line = $stream->readLine()) !== null) {
            $headers->addLine(new RawHeaderLine($line));
        }
        $body = new MemoryStream(StreamReader::readAll($stream));

        return $this->buildPart(new RawMessage($headers, $body), 1, 'text/plain; charset=us-ascii', null);
    }

    /**
     * @return Part[]
     */
    private function parseMultipart(ContentType $contentType, string $boundary, StreamInterface $stream, int $depth): array
    {
        $parts = [];
        foreach (new MultipartStream($stream, $boundary) as $rawPart) {
            $parts[] = $this->buildPart(
                $rawPart,
                $depth,
                // RFC 2046 §5.1.5: in a digest, a part without a type is a message.
                $contentType->subtype === 'digest' ? 'message/rfc822' : 'text/plain; charset=us-ascii',
                $contentType->subtype === 'signed' ? $rawPart->bytes() : null,
            );
        }

        return $parts;
    }

    private function buildPart(RawMessage $raw, int $depth, string $defaultType, ?string $bytes): Part
    {
        $headers = $this->headerParser->parse($raw->headers);
        $decoded = EncodingLayers::ofContent($headers)->decode($raw->body, $this->decoderProvider);

        $contentType = $headers->contentType();
        $boundary = $contentType?->isMultipart() ? $contentType->boundary() : null;

        if ($boundary === null || $depth >= self::MAX_DEPTH) {
            return new Part($headers, new Body($decoded), [], $bytes, $defaultType);
        }

        $body = new Body($decoded);
        $children = $this->parseMultipart($contentType, $boundary, new MemoryStream($body->contents()), $depth + 1);

        return new Part($headers, Body::fromString($body->contents()), $children, $bytes, $defaultType);
    }
}
