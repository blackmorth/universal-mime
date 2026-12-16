<?php

declare(strict_types=1);

namespace UniversalMime\Reassembly;

use UniversalMime\Model\Message;

/**
 * Splits a message too large for its transport into messages the recipient joins back
 * (message/partial in email, chunks in MSRP).
 */
interface MessageSplitterInterface
{
    /**
     * @return non-empty-list<Message> the message itself if it does not need splitting
     */
    public function split(Message $message): array;
}
