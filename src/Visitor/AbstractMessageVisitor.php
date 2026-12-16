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
 * Visiteur qui ne fait rien : on ne surcharge que ce dont on a besoin.
 */
abstract class AbstractMessageVisitor implements MessageVisitor
{
    public function enterMessage(Message $message): void
    {
    }

    public function leaveMessage(Message $message): void
    {
    }

    public function visitStartLine(StartLine $startLine): void
    {
    }

    public function visitHeader(Header $header): void
    {
    }

    public function enterPart(Part $part): void
    {
    }

    public function leavePart(Part $part): void
    {
    }

    public function visitBody(Body $body, Entity $entity): void
    {
    }

    public function visitTrailer(Header $trailer): void
    {
    }
}
