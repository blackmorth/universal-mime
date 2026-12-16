<?php

declare(strict_types=1);

namespace UniversalMime\Http;

use UniversalMime\Model\Header;
use UniversalMime\Model\Message;
use UniversalMime\Writer\MessageWriter;
use UniversalMime\Writer\WrittenEntity;

/**
 * Message ready for binary framing: fields, encoded body, trailers.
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
    ) {}

    public static function of(Message $message, MessageWriter $writer, string $defaultScheme): self
    {
        $entity = self::entity($message, $writer);

        return new self(
            HttpFields::write($message, $entity->headers, $defaultScheme),
            $entity->body,
            $message->trailers === null ? [] : HttpFields::plain($message->trailers),
        );
    }

    /**
     * The encoded body and its headers, for a transport that frames the body itself (HTTP/2,
     * HTTP/3, a PSR-7 client).
     */
    public static function entity(Message $message, MessageWriter $writer): WrittenEntity
    {
        $entity = $writer->assemble($message);
        $headers = $entity->headers;

        // Recomputed only if it may be wrong: a response to HEAD announces it without a body.
        if ($headers->has('Content-Length') && $entity->body !== '') {
            $headers = $headers->with('Content-Length', (string) \strlen($entity->body));
        } elseif ($headers->has('Content-Length') && $message->startLine?->statusCode === null) {
            $headers = $headers->with('Content-Length', '0');
        }

        return new WrittenEntity($headers, $entity->body);
    }
}
