<?php

declare(strict_types=1);

namespace UniversalMime\Writer;

use UniversalMime\Attributes\RFC;
use UniversalMime\Encoding\EncodingLayers;
use UniversalMime\Encoding\Transfer\TransferEncoderRegistry;
use UniversalMime\Model\BoundaryGenerator;
use UniversalMime\Model\ContentType;
use UniversalMime\Model\HeaderBag;
use UniversalMime\Model\Part;

#[RFC([
    ['2046', 'Multipart Media Type: Common Syntax (section 5.1.1)'],
])]
final class MultipartWriter
{
    public function __construct(
        private readonly HeaderWriter $headerWriter,
        private readonly TransferEncoderRegistry $encoders,
    ) {
    }

    /**
     * Assembles the parts into a multipart body. The boundary from the headers is kept,
     * unless it is missing or appears in a part.
     *
     * @param Part[] $parts
     */
    public function write(HeaderBag $headers, array $parts, bool $isEmail): WrittenEntity
    {
        $written = [];
        foreach ($parts as $part) {
            $written[] = $this->pieces($part, $isEmail);
        }

        $declared = $headers->contentType();
        $contentType = $declared?->isMultipart() ? $declared : new ContentType('multipart', 'mixed');

        $boundary = $contentType->boundary();
        if ($boundary === null || !$this->isUsable($boundary, array_merge(...$written))) {
            $boundary = BoundaryGenerator::generate();
            $headers = $headers->with('Content-Type', $contentType->withParam('boundary', $boundary)->toHeaderValue());
        }

        // A single assembly: each copy of a large part costs a whole allocation.
        $body = [];
        foreach ($written as $pieces) {
            array_push($body, "--{$boundary}\r\n", ...$pieces);
            $body[] = "\r\n";
        }
        $body[] = "--{$boundary}--\r\n";

        return new WrittenEntity($headers, implode('', $body));
    }

    public function writePart(Part $part, bool $isEmail): string
    {
        return implode('', $this->pieces($part, $isEmail));
    }

    /**
     * The part written in pieces (headers, then encoded body), to assemble only once.
     *
     * @return list<string>
     */
    private function pieces(Part $part, bool $isEmail): array
    {
        if ($part->raw !== null) {
            return [$part->raw];
        }

        $entity = $part->children === []
            ? new WrittenEntity($part->headers, $part->body->contents())
            : $this->write($part->headers, $part->children, $isEmail);

        return [
            $this->headerWriter->write($entity->headers, $isEmail) . "\r\n",
            EncodingLayers::ofContent($entity->headers)->encode($entity->body, $this->encoders),
        ];
    }

    /**
     * Also rejects a line that merely starts with the boundary: some
     * readers settle for that to recognise a delimiter.
     *
     * @param string[] $writtenParts
     */
    public function isUsable(string $boundary, array $writtenParts): bool
    {
        // RFC 2046 §5.1.1: 1 to 70 characters, without a trailing space.
        if (!preg_match('/^[0-9A-Za-z\'()+_,.\/:=? -]{0,69}[0-9A-Za-z\'()+_,.\/:=?-]$/D', $boundary)) {
            return false;
        }

        foreach ($writtenParts as $part) {
            // Without copying the part to add a leading "\n".
            if (str_starts_with($part, "--{$boundary}") || str_contains($part, "\n--{$boundary}")) {
                return false;
            }
        }

        return true;
    }
}
