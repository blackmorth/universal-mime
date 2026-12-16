<?php

declare(strict_types=1);

namespace UniversalMime\Model;

use UniversalMime\Attributes\RFC;

/**
 * A message has either a body ($body), or parts ($parts) if it is multipart.
 * Without a start-line, it is an internet message (email).
 */
#[RFC([
    ['5322', 'Internet Message Format'],
    ['2045', 'MIME Message'],
])]
final class Message implements Entity
{
    use HasContent;

    /**
     * @param Part[] $parts
     * @param ?string $msrpFlag MSRP only: "$" complete message, "+" more to come, "#" aborted
     * @param ?HeaderBag $trailers fields sent after the body: HTTP/2, HTTP/3, and HTTP/1.1 chunked when announced by Trailer
     */
    public function __construct(
        public readonly ?StartLine $startLine,
        public readonly HeaderBag $headers,
        public readonly ?Body $body = null,
        public readonly array $parts = [],
        public readonly ?string $msrpFlag = null,
        public readonly ?HeaderBag $trailers = null,
    ) {}

    private function defaultContentType(): string
    {
        return 'text/plain; charset=us-ascii';
    }

    /**
     * Message whose content is a part: its headers are added to the message's.
     */
    public static function withContent(?StartLine $startLine, HeaderBag $headers, Part $content): self
    {
        return new self(
            $startLine,
            new HeaderBag([...$headers->headers(), ...$content->headers->headers()]),
            $content->children === [] ? $content->body : null,
            $content->children,
        );
    }

    public function bodyParts(): array
    {
        return $this->parts;
    }

    /**
     * The message content seen as a part, without the message's own headers.
     */
    public function content(): Part
    {
        return new Part(
            new HeaderBag(array_values(array_filter($this->headers->headers(), self::describesContent(...)))),
            $this->body ?? Body::fromString(''),
            $this->parts,
        );
    }

    /**
     * Replaces the content and keeps the message's headers.
     */
    public function withReplacedContent(Part $content): self
    {
        $ownHeaders = array_filter($this->headers->headers(), static fn(Header $header): bool => !self::describesContent($header));

        return self::withContent($this->startLine, new HeaderBag(array_values($ownHeaders)), $content);
    }

    /**
     * Content-Length belongs to the message: it gives the size of what travels.
     */
    private static function describesContent(Header $header): bool
    {
        return str_starts_with($header->lowerName(), 'content-') && $header->lowerName() !== 'content-length';
    }
}
