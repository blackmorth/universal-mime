<?php

declare(strict_types=1);

namespace UniversalMime\Rtsp;

use UniversalMime\Attributes\RFC;

/**
 * Binary data (RTP, RTCP…) carried on the RTSP connection between messages: "$", a channel
 * identifier on one octet, then the length of the data on two octets, network order.
 */
#[RFC([
    ['7826', 'RTSP 2.0: Interleaved Binary Data (section 14)'],
    ['2326', 'RTSP 1.0: Embedded (Interleaved) Binary Data (section 10.12)'],
])]
final readonly class InterleavedFrame
{
    public const MARKER = '$';
    public const HEADER_LENGTH = 4;
    public const MAX_PAYLOAD = 0xFFFF;

    public function __construct(
        public int $channel,
        public string $payload,
    ) {
        if ($channel < 0 || $channel > 0xFF) {
            throw new \InvalidArgumentException('An interleaved channel is one octet: 0 to 255.');
        }
        if (\strlen($payload) > self::MAX_PAYLOAD) {
            throw new \InvalidArgumentException('An interleaved frame carries at most 65535 octets.');
        }
    }

    public function toBytes(): string
    {
        return self::MARKER . pack('Cn', $this->channel, \strlen($this->payload)) . $this->payload;
    }
}
