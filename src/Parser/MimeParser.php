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
     * Chaque niveau recopie le corps en mémoire : sans limite, un petit message piégé
     * coûterait très cher. Au-delà, la partie garde son corps brut et n'a pas d'enfants.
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

        return $this->parseMultipart($boundary, $stream, 1);
    }

    /**
     * @return Part[]
     */
    private function parseMultipart(string $boundary, StreamInterface $stream, int $depth): array
    {
        $parts = [];
        foreach (new MultipartStream($stream, $boundary) as $rawPart) {
            $parts[] = $this->buildPart($rawPart, $depth);
        }

        return $parts;
    }

    private function buildPart(RawMessage $raw, int $depth): Part
    {
        $headers = $this->headerParser->parse($raw->headers);
        $decoded = EncodingLayers::ofContent($headers)->decode($raw->body, $this->decoderProvider);

        $contentType = $headers->contentType();
        $boundary = $contentType?->isMultipart() ? $contentType->boundary() : null;

        if ($boundary === null || $depth >= self::MAX_DEPTH) {
            return new Part($headers, new Body($decoded));
        }

        $body = new Body($decoded);
        $children = $this->parseMultipart($boundary, new MemoryStream($body->contents()), $depth + 1);

        return new Part($headers, Body::fromString($body->contents()), $children);
    }
}
