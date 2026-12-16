<?php

declare(strict_types=1);

namespace UniversalMime\Visitor;

use UniversalMime\Model\Entity;
use UniversalMime\Model\Body;

/**
 * What visitors show of a body: type, decoded size and encodings applied
 * on the wire (transfer, compression, chunked).
 */
final class BodySummary
{
    /**
     * @param list<string> $encodings in header order, lowercase
     */
    private function __construct(
        public readonly string $mediaType,
        public readonly int $size,
        public readonly array $encodings,
    ) {
    }

    public static function of(Body $body, Entity $entity): self
    {
        $encodings = [];
        foreach (['Content-Transfer-Encoding', 'Content-Encoding', 'Transfer-Encoding'] as $name) {
            foreach ($entity->headers()->all($name) as $header) {
                array_push($encodings, ...array_map(trim(...), explode(',', strtolower($header->value))));
            }
        }

        return new self($entity->contentType()->mime(), \strlen($body->contents()), $encodings);
    }

    /** "application/sdp, 142 bytes, base64" */
    public function describe(): string
    {
        return implode(', ', [$this->mediaType, "{$this->size} bytes", ...$this->encodings]);
    }
}
