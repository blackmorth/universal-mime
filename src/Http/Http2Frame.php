<?php

declare(strict_types=1);

namespace UniversalMime\Http;

use UniversalMime\Attributes\RFC;

#[RFC([
    ['9113', 'HTTP/2: Frame Format (section 4.1) and Definitions (section 6)'],
])]
final class Http2Frame
{
    public const DATA = 0x0;
    public const HEADERS = 0x1;
    public const RST_STREAM = 0x3;
    public const SETTINGS = 0x4;
    public const PUSH_PROMISE = 0x5;
    public const CONTINUATION = 0x9;

    public const END_STREAM = 0x1;
    public const END_HEADERS = 0x4;
    public const PADDED = 0x8;
    public const PRIORITY = 0x20;

    public const HEADER_LENGTH = 9;

    public function __construct(
        public readonly int $type,
        public readonly int $flags,
        public readonly int $streamId,
        public readonly string $payload,
    ) {
    }

    public function has(int $flag): bool
    {
        return ($this->flags & $flag) !== 0;
    }

    public function toBytes(): string
    {
        return substr(pack('N', \strlen($this->payload)), 1)
            . pack('CCN', $this->type, $this->flags, $this->streamId)
            . $this->payload;
    }
}
