<?php

declare(strict_types=1);

namespace UniversalMime\Visitor;

use UniversalMime\Model\Entity;
use UniversalMime\Exception\ParseException;
use UniversalMime\Model\Message;
use UniversalMime\Model\Part;
use UniversalMime\UniversalMime;

/**
 * Walks a message and its part tree, calling a visitor: the recursion over
 * parts and children is written here once. The model classes stay untouched.
 */
final class MessageWalker
{
    /**
     * Guard against too deep a recursion (nested multiparts, attached messages inside
     * attached messages): beyond it, the entity is visited as a leaf.
     */
    public const MAX_DEPTH = 64;

    /**
     * @param bool $openEmbedded open attached messages (UniversalMime::open()) and walk them
     */
    public function __construct(private readonly bool $openEmbedded = true)
    {
    }

    public function walk(Message $message, MessageVisitor $visitor): void
    {
        $this->message($message, $visitor, 0);
    }

    private function message(Message $message, MessageVisitor $visitor, int $depth): void
    {
        $visitor->enterMessage($message);
        if ($message->startLine !== null) {
            $visitor->visitStartLine($message->startLine);
        }
        $this->entity($message, $visitor, $depth);
        foreach ($message->trailers ?? [] as $trailer) {
            $visitor->visitTrailer($trailer);
        }
        $visitor->leaveMessage($message);
    }

    private function part(Part $part, MessageVisitor $visitor, int $depth): void
    {
        $visitor->enterPart($part);
        $this->entity($part, $visitor, $depth);
        $visitor->leavePart($part);
    }

    /** What a message and a part have in common: headers, then parts or body. */
    private function entity(Entity $entity, MessageVisitor $visitor, int $depth): void
    {
        foreach ($entity->headers() as $header) {
            $visitor->visitHeader($header);
        }
        $children = $entity->bodyParts();
        if ($depth >= self::MAX_DEPTH || $children === []) {
            $body = $entity->body();
            if ($body !== null) {
                $visitor->visitBody($body, $entity);
            }
            $embedded = $depth < self::MAX_DEPTH ? $this->embedded($entity) : null;
            if ($embedded !== null) {
                $this->message($embedded, $visitor, $depth + 1);
            }

            return;
        }
        foreach ($children as $child) {
            $this->part($child, $visitor, $depth + 1);
        }
    }

    private function embedded(Entity $entity): ?Message
    {
        if (!$this->openEmbedded) {
            return null;
        }
        try {
            $opened = UniversalMime::open($entity);
        } catch (ParseException) {
            // An unreadable attached message stays an ordinary body.
            return null;
        }

        return $opened instanceof Message ? $opened : null;
    }
}
