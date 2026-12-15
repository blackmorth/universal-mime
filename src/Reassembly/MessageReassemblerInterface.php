<?php

declare(strict_types=1);

namespace UniversalMime\Reassembly;

use UniversalMime\Model\Message;

/**
 * Recolle les morceaux d'un message reçus un à un, dans n'importe quel ordre.
 */
interface MessageReassemblerInterface
{
    /**
     * Rend le message complet, ou null s'il manque encore des morceaux. Un message qui
     * n'est pas un morceau est rendu tel quel.
     */
    public function add(Message $message): ?Message;
}
