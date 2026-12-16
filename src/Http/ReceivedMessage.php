<?php

declare(strict_types=1);

namespace UniversalMime\Http;

use UniversalMime\Model\Message;

/**
 * A message and its stream: responses arrive in any order, only the
 * stream number links them to their request.
 */
final class ReceivedMessage
{
    /**
     * @param bool $isPromised request announced by the server (PUSH_PROMISE), whose
     *                         response will follow on this stream
     */
    public function __construct(
        public readonly int $streamId,
        public readonly Message $message,
        public readonly bool $isPromised = false,
    ) {
    }
}
