<?php

declare(strict_types=1);

namespace UniversalMime\Http;

use UniversalMime\Model\Header;
use UniversalMime\Model\Message;
use UniversalMime\Writer\MessageWriter;

/**
 * Message prêt pour un cadrage binaire : champs, corps encodé, trailers.
 *
 * @internal
 */
final class OutgoingMessage
{
    /**
     * @param list<Header> $fields
     * @param list<Header> $trailers
     */
    private function __construct(
        public readonly array $fields,
        public readonly string $body,
        public readonly array $trailers,
    ) {
    }

    public static function of(Message $message, MessageWriter $writer, string $defaultScheme): self
    {
        $entity = $writer->assemble($message);
        $headers = $entity->headers;

        // Recalculé seulement s'il peut être faux : une réponse à HEAD l'annonce sans corps.
        if ($headers->has('Content-Length') && $entity->body !== '') {
            $headers = $headers->with('Content-Length', (string) \strlen($entity->body));
        } elseif ($headers->has('Content-Length') && $message->startLine?->statusCode === null) {
            $headers = $headers->with('Content-Length', '0');
        }

        return new self(
            HttpFields::write($message, $headers, $defaultScheme),
            $entity->body,
            $message->trailers === null ? [] : HttpFields::plain($message->trailers)
        );
    }
}
