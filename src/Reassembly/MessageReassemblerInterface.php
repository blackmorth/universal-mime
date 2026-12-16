<?php

declare(strict_types=1);

namespace UniversalMime\Reassembly;

use UniversalMime\Model\Message;

/**
 * Joins back the pieces of a message received one by one, in any order.
 */
interface MessageReassemblerInterface
{
    /**
     * Returns the complete message, or null if pieces are still missing. A message that
     * is not a piece is returned as is.
     */
    public function add(Message $message): ?Message;
}
