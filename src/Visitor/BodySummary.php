<?php

declare(strict_types=1);

namespace UniversalMime\Visitor;

use UniversalMime\Model\Body;
use UniversalMime\Model\Message;
use UniversalMime\Model\Part;

/**
 * Ce que les visiteurs montrent d'un corps : type, taille décodée et encodages appliqués
 * sur le réseau (transfert, compression, chunked).
 */
final class BodySummary
{
    /**
     * @param list<string> $encodings dans l'ordre des headers, en minuscules
     */
    private function __construct(
        public readonly string $mediaType,
        public readonly int $size,
        public readonly array $encodings,
    ) {
    }

    public static function of(Body $body, Message|Part $entity): self
    {
        $encodings = [];
        foreach (['Content-Transfer-Encoding', 'Content-Encoding', 'Transfer-Encoding'] as $name) {
            foreach ($entity->headers->all($name) as $header) {
                array_push($encodings, ...array_map(trim(...), explode(',', strtolower($header->value))));
            }
        }

        return new self($entity->contentType()->mime(), \strlen($body->contents()), $encodings);
    }

    /** "application/sdp, 142 octets, base64" */
    public function describe(): string
    {
        return implode(', ', [$this->mediaType, "{$this->size} octets", ...$this->encodings]);
    }
}
