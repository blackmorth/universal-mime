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
     * Assemble les parties en un corps multipart. La boundary des headers est gardée,
     * sauf si elle manque ou apparaît dans une partie.
     *
     * @param Part[] $parts
     */
    public function write(HeaderBag $headers, array $parts, bool $isEmail): WrittenEntity
    {
        $written = [];
        foreach ($parts as $part) {
            $written[] = $this->writePart($part, $isEmail);
        }

        $declared = $headers->contentType();
        $contentType = $declared?->isMultipart() ? $declared : new ContentType('multipart', 'mixed');

        $boundary = $contentType->boundary();
        if ($boundary === null || !$this->isUsable($boundary, $written)) {
            $boundary = BoundaryGenerator::generate();
            $headers = $headers->with('Content-Type', $contentType->withParam('boundary', $boundary)->toHeaderValue());
        }

        $body = '';
        foreach ($written as $part) {
            $body .= "--{$boundary}\r\n{$part}\r\n";
        }

        return new WrittenEntity($headers, $body . "--{$boundary}--\r\n");
    }

    public function writePart(Part $part, bool $isEmail): string
    {
        if ($part->raw !== null) {
            return $part->raw;
        }

        $entity = $part->children === []
            ? new WrittenEntity($part->headers, $part->body->contents())
            : $this->write($part->headers, $part->children, $isEmail);

        return $this->headerWriter->write($entity->headers, $isEmail)
            . "\r\n"
            . EncodingLayers::ofContent($entity->headers)->encode($entity->body, $this->encoders);
    }

    /**
     * Refuse aussi une ligne qui ne fait que commencer par la boundary : certains
     * lecteurs s'en contentent pour reconnaître un délimiteur.
     *
     * @param string[] $writtenParts
     */
    private function isUsable(string $boundary, array $writtenParts): bool
    {
        // RFC 2046 §5.1.1 : 1 à 70 caractères, sans espace final.
        if (!preg_match('/^[0-9A-Za-z\'()+_,.\/:=? -]{0,69}[0-9A-Za-z\'()+_,.\/:=?-]$/D', $boundary)) {
            return false;
        }

        foreach ($writtenParts as $part) {
            if (str_contains("\n" . $part, "\n--" . $boundary)) {
                return false;
            }
        }

        return true;
    }
}
