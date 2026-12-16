<?php

declare(strict_types=1);

namespace UniversalMime\Visitor;

use UniversalMime\Model\Entity;
use UniversalMime\Model\Body;
use UniversalMime\Model\Header;
use UniversalMime\Model\Message;
use UniversalMime\Model\Part;
use UniversalMime\Model\StartLine;

/**
 * Reçoit les éléments d'un message dans l'ordre où MessageWalker les parcourt : start-line,
 * headers, puis le corps ou les parties, puis les trailers. Les paires enter/leave encadrent
 * ce qui appartient à un message ou à une partie.
 */
interface MessageVisitor
{
    /** Le message racine, ou un message joint (message/rfc822, DSN, sipfrag…) ouvert dans une partie. */
    public function enterMessage(Message $message): void;

    public function leaveMessage(Message $message): void;

    public function visitStartLine(StartLine $startLine): void;

    /** Un header du message ou de la partie en cours. */
    public function visitHeader(Header $header): void;

    public function enterPart(Part $part): void;

    public function leavePart(Part $part): void;

    /**
     * Le corps décodé d'un message ou d'une partie sans sous-parties.
     *
     * @param Entity $entity ce qui porte le corps, et les headers qui le décrivent
     */
    public function visitBody(Body $body, Entity $entity): void;

    /** Un trailer HTTP/2 ou HTTP/3, après le corps. */
    public function visitTrailer(Header $trailer): void;
}
