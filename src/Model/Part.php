<?php

declare(strict_types=1);

namespace UniversalMime\Model;

use UniversalMime\Wire\Octets;
use UniversalMime\Text\FlowedText;
use UniversalMime\Attributes\RFC;

/**
 * A MIME part. For a nested multipart, $children holds its parts and $body
 * the raw text they come from; when writing, $children wins.
 */
#[RFC([
    ['2045', 'MIME Message Format'],
    ['2046', 'Media Types (Multipart Structure)'],
])]
final class Part implements Entity
{
    use HasContent;

    /** Maximum length of a "7bit" line (RFC 2045 §2.7). */
    private const MAX_7BIT_LINE = 998;

    /**
     * @param Part[] $children
     * @param ?string $raw exact octets received, kept only for the parts of a
     *                     multipart/signed: the signature covers them. Writing reuses them as is.
     * @param string $defaultType type imposed by the parent multipart when Content-Type is missing
     */
    public function __construct(
        public readonly HeaderBag $headers,
        public readonly Body $body,
        public readonly array $children = [],
        public readonly ?string $raw = null,
        private readonly string $defaultType = 'text/plain; charset=us-ascii',
    ) {
    }

    public function bodyParts(): array
    {
        return $this->children;
    }

    public function content(): Part
    {
        return $this;
    }

    private function defaultContentType(): string
    {
        return $this->defaultType;
    }

    /**
     * UTF-8 text. Line endings become CRLF, the canonical form of MIME text.
     *
     * @param bool $flowed text/plain only: cuts long lines as format=flowed
     *                     (RFC 3676), which a reader joins back into paragraphs
     */
    public static function text(string $text, string $subtype = 'plain', bool $flowed = false): self
    {
        $flowed = $flowed && $subtype === 'plain';
        $text = $flowed ? FlowedText::flow($text) : (preg_replace('/\r\n|\r|\n/', "\r\n", $text) ?? $text);
        $fits7Bit = !preg_match('/[^\x01-\x7F]|[^\r\n]{' . (self::MAX_7BIT_LINE + 1) . '}/', $text);

        return new self(
            new HeaderBag([
                new Header('Content-Type', "text/{$subtype}; charset=utf-8" . ($flowed ? '; format=flowed' : '')),
                new Header('Content-Transfer-Encoding', $fits7Bit ? '7bit' : 'quoted-printable'),
            ]),
            Body::fromString($text)
        );
    }

    /**
     * @param string|Body $contents a Body read from a stream is only loaded when written;
     *                              UniversalMime::writeChunks() then encodes it in chunks
     */
    public static function attachment(
        string|Body $contents,
        string $filename,
        string $mimeType = 'application/octet-stream'
    ): self {
        // RFC 2046 §5.2.1: an attached message cannot be base64-encoded.
        $encoding = str_starts_with(strtolower($mimeType), 'message/')
            ? (Octets::hasEightBit($contents instanceof Body ? $contents->contents() : $contents) ? '8bit' : '7bit')
            : 'base64';
        $disposition = new ContentDisposition('attachment', [new Parameter('filename', $filename)]);

        return new self(
            new HeaderBag([
                new Header('Content-Type', $mimeType),
                new Header('Content-Disposition', $disposition->toHeaderValue()),
                new Header('Content-Transfer-Encoding', $encoding),
            ]),
            $contents instanceof Body ? $contents : Body::fromString($contents)
        );
    }

    /**
     * File displayed by the HTML that refers to it with "cid:" (RFC 2392), in base64.
     *
     * @param string $contentId without angle brackets
     */
    public static function inline(Body $contents, string $filename, string $mimeType, string $contentId): self
    {
        $disposition = new ContentDisposition('inline', [new Parameter('filename', $filename)]);

        return new self(
            new HeaderBag([
                new Header('Content-Type', $mimeType),
                new Header('Content-Disposition', $disposition->toHeaderValue()),
                new Header('Content-ID', "<{$contentId}>"),
                new Header('Content-Transfer-Encoding', 'base64'),
            ]),
            $contents
        );
    }

    /**
     * The boundary is chosen when writing.
     */
    public static function multipart(string $subtype, self ...$children): self
    {
        return new self(
            new HeaderBag([new Header('Content-Type', "multipart/{$subtype}")]),
            Body::fromString(''),
            array_values($children)
        );
    }
}
