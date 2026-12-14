<?php

declare(strict_types=1);

namespace UniversalMime\Http;

use UniversalMime\Attributes\RFC;
use UniversalMime\Exception\ParseException;

#[RFC([
    ['9114', 'HTTP/3: Frame Format (section 7.1) and Definitions (section 7.2)'],
])]
final class Http3Frame
{
    public const DATA = 0x0;
    public const HEADERS = 0x1;
    public const CANCEL_PUSH = 0x3;
    public const SETTINGS = 0x4;
    public const PUSH_PROMISE = 0x5;
    public const GOAWAY = 0x7;
    public const MAX_PUSH_ID = 0xD;

    /** Interdites sur un flux de requête : flux de contrôle, ou restes de HTTP/2 (§7.2.8). */
    public const FORBIDDEN_ON_REQUEST_STREAM = [
        self::CANCEL_PUSH, self::SETTINGS, self::GOAWAY, self::MAX_PUSH_ID, 0x2, 0x6, 0x8, 0x9,
    ];

    public function __construct(
        public readonly int $type,
        public readonly string $payload,
    ) {
    }

    /**
     * @return list<self>
     */
    public static function readAll(string $bytes): array
    {
        $frames = [];
        $offset = 0;

        while ($offset < \strlen($bytes)) {
            $type = QuicInteger::read($bytes, $offset);
            $length = $type === null ? null : QuicInteger::read($bytes, $offset + $type[1]);
            if ($type === null || $length === null) {
                throw new ParseException('Trame HTTP/3 tronquée.');
            }

            $offset += $type[1] + $length[1];
            if ($length[0] > \strlen($bytes) - $offset) {
                throw new ParseException('Trame HTTP/3 tronquée.');
            }

            $frames[] = new self($type[0], substr($bytes, $offset, $length[0]));
            $offset += $length[0];
        }

        return $frames;
    }

    public function toBytes(): string
    {
        return QuicInteger::write($this->type) . QuicInteger::write(\strlen($this->payload)) . $this->payload;
    }
}
