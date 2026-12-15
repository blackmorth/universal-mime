<?php

declare(strict_types=1);

namespace UniversalMime\Reassembly;

use UniversalMime\Model\Message;

/**
 * Découpe un message trop gros pour son transport en messages que le destinataire recolle
 * (message/partial en email, chunks en MSRP).
 */
interface MessageSplitterInterface
{
    /**
     * @return non-empty-list<Message> le message lui-même s'il n'a pas à être découpé
     */
    public function split(Message $message): array;
}
