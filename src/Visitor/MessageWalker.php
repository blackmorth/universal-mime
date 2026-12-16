<?php

declare(strict_types=1);

namespace UniversalMime\Visitor;

use UniversalMime\Model\Entity;
use UniversalMime\Exception\ParseException;
use UniversalMime\Model\Message;
use UniversalMime\Model\Part;
use UniversalMime\UniversalMime;

/**
 * Parcourt un message et son arbre de parties en appelant un visiteur : la récursion sur
 * parts et children est écrite ici une seule fois. Les classes du modèle restent intactes.
 */
final class MessageWalker
{
    /**
     * Garde contre une récursion trop profonde (multipart imbriqués, messages joints dans
     * des messages joints) : au-delà, l'entité est visitée comme une feuille.
     */
    public const MAX_DEPTH = 64;

    /**
     * @param bool $openEmbedded ouvrir les messages joints (UniversalMime::open()) et les parcourir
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

    /** Ce qu'un message et une partie ont en commun : headers, puis parties ou corps. */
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
            // Un message joint illisible reste un corps ordinaire.
            return null;
        }

        return $opened instanceof Message ? $opened : null;
    }
}
