<?php

declare(strict_types=1);

namespace UniversalMime\Tests\Visitor;

use UniversalMime\Model\Message;
use UniversalMime\Model\Part;
use UniversalMime\Visitor\AbstractMessageVisitor;

/** Ne surcharge que ce qu'il compte : l'usage prévu de AbstractMessageVisitor. */
final class CountingVisitor extends AbstractMessageVisitor
{
    public int $messages = 0;
    public int $parts = 0;

    public function enterMessage(Message $message): void
    {
        ++$this->messages;
    }

    public function enterPart(Part $part): void
    {
        ++$this->parts;
    }
}
