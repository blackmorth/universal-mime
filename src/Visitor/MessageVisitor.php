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
 * Receives the elements of a message in the order MessageWalker walks them: start-line,
 * headers, then the body or the parts, then the trailers. The enter/leave pairs enclose
 * what belongs to a message or a part.
 */
interface MessageVisitor
{
    /** The root message, or an attached message (message/rfc822, DSN, sipfrag…) opened in a part. */
    public function enterMessage(Message $message): void;

    public function leaveMessage(Message $message): void;

    public function visitStartLine(StartLine $startLine): void;

    /** A header of the current message or part. */
    public function visitHeader(Header $header): void;

    public function enterPart(Part $part): void;

    public function leavePart(Part $part): void;

    /**
     * The decoded body of a message or a part without subparts.
     *
     * @param Entity $entity what carries the body, and the headers describing it
     */
    public function visitBody(Body $body, Entity $entity): void;

    /** An HTTP/2 or HTTP/3 trailer, after the body. */
    public function visitTrailer(Header $trailer): void;
}
