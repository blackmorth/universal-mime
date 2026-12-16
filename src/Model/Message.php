<?php

declare(strict_types=1);

namespace UniversalMime\Model;

use UniversalMime\Attributes\RFC;

/**
 * Un message a soit un corps ($body), soit des parties ($parts) s'il est multipart.
 * Sans start-line, c'est un message internet (email).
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
     * @param ?string $msrpFlag MSRP seulement : "$" message complet, "+" suite à venir, "#" abandonné
     * @param ?HeaderBag $trailers HTTP/2 et HTTP/3 seulement : champs envoyés après le corps
     */
    public function __construct(
        public readonly ?StartLine $startLine,
        public readonly HeaderBag $headers,
        public readonly ?Body $body = null,
        public readonly array $parts = [],
        public readonly ?string $msrpFlag = null,
        public readonly ?HeaderBag $trailers = null,
    ) {
    }

    private function defaultContentType(): string
    {
        return 'text/plain; charset=us-ascii';
    }

    /**
     * Message dont le contenu est une partie : ses headers s'ajoutent à ceux du message.
     */
    public static function withContent(?StartLine $startLine, HeaderBag $headers, Part $content): self
    {
        return new self(
            $startLine,
            new HeaderBag([...$headers->headers(), ...$content->headers->headers()]),
            $content->children === [] ? $content->body : null,
            $content->children
        );
    }

    public function bodyParts(): array
    {
        return $this->parts;
    }

    /**
     * Contenu du message vu comme une partie, sans les headers du message lui-même.
     */
    public function content(): Part
    {
        return new Part(
            new HeaderBag(array_values(array_filter($this->headers->headers(), self::describesContent(...)))),
            $this->body ?? Body::fromString(''),
            $this->parts
        );
    }

    /**
     * Remplace le contenu et garde les headers du message.
     */
    public function withReplacedContent(Part $content): self
    {
        $ownHeaders = array_filter($this->headers->headers(), static fn (Header $header): bool => !self::describesContent($header));

        return self::withContent($this->startLine, new HeaderBag(array_values($ownHeaders)), $content);
    }

    /**
     * Content-Length appartient au message : il donne la taille de ce qui circule.
     */
    private static function describesContent(Header $header): bool
    {
        return str_starts_with($header->lowerName(), 'content-') && $header->lowerName() !== 'content-length';
    }
}
