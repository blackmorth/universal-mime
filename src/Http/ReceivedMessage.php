<?php

declare(strict_types=1);

namespace UniversalMime\Http;

use UniversalMime\Model\Message;

/**
 * Un message et son flux : les réponses arrivent dans un ordre quelconque, seul le
 * numéro de flux les relie à leur requête.
 */
final class ReceivedMessage
{
    /**
     * @param bool $isPromised requête annoncée par le serveur (PUSH_PROMISE), dont la
     *                         réponse suivra sur ce flux
     */
    public function __construct(
        public readonly int $streamId,
        public readonly Message $message,
        public readonly bool $isPromised = false,
    ) {
    }
}
