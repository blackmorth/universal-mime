<?php

declare(strict_types=1);

namespace UniversalMime\Http;

use UniversalMime\Attributes\RFC;
use UniversalMime\Http\Compression\HpackEncoder;
use UniversalMime\Model\Message;
use UniversalMime\Writer\MessageWriter;

/**
 * Writes a message as HTTP/2 frames. Flow control is left to the caller: do not
 * send more DATA than the other side's window (65535 octets initially).
 */
#[RFC([
    ['9113', 'HTTP/2: HTTP Message Framing (section 8.1)'],
])]
final class Http2Writer
{
    /** First octets sent by a client, followed by a settings() frame. */
    public const PREFACE = "PRI * HTTP/2.0\r\n\r\nSM\r\n\r\n";

    private readonly HpackEncoder $hpack;

    /** @var int<16384, 16777215> */
    private readonly int $maxFrameSize;

    /**
     * @param int $maxFrameSize the other side's SETTINGS_MAX_FRAME_SIZE
     */
    public function __construct(
        int $maxFrameSize = 16384,
        private readonly MessageWriter $writer = new MessageWriter(),
    ) {
        if ($maxFrameSize < 16384 || $maxFrameSize > 16777215) {
            throw new \InvalidArgumentException('Taille de trame HTTP/2 hors limites.');
        }
        $this->maxFrameSize = $maxFrameSize;
        $this->hpack = new HpackEncoder();
    }

    public function write(Message $message, int $streamId, string $defaultScheme = 'https'): string
    {
        if ($streamId < 1 || $streamId > 0x7FFFFFFF) {
            throw new \InvalidArgumentException('HTTP/2 stream number out of range.');
        }

        $outgoing = OutgoingMessage::of($message, $this->writer, $defaultScheme);
        $hasTrailers = $outgoing->trailers !== [];
        $hasBody = $outgoing->body !== '';

        $frames = $this->headers($outgoing->fields, $streamId, !$hasBody && !$hasTrailers);

        if ($hasBody) {
            $blocks = str_split($outgoing->body, $this->maxFrameSize);
            $last = \count($blocks) - 1;
            foreach ($blocks as $i => $block) {
                $flags = $i === $last && !$hasTrailers ? Http2Frame::END_STREAM : 0;
                $frames .= (new Http2Frame(Http2Frame::DATA, $flags, $streamId, $block))->toBytes();
            }
        }

        return $hasTrailers ? $frames . $this->headers($outgoing->trailers, $streamId, true) : $frames;
    }

    /**
     * First frame, mandatory on both sides.
     *
     * @param array<int, int> $settings identifier => value
     */
    public static function settings(array $settings = []): string
    {
        $payload = '';
        foreach ($settings as $identifier => $value) {
            $payload .= pack('nN', $identifier, $value);
        }

        return (new Http2Frame(Http2Frame::SETTINGS, 0, 0, $payload))->toBytes();
    }

    /**
     * @param \UniversalMime\Model\Header[] $fields
     */
    private function headers(array $fields, int $streamId, bool $endsStream): string
    {
        $blocks = str_split($this->hpack->encode($fields), $this->maxFrameSize);
        $last = \count($blocks) - 1;
        $frames = '';

        foreach ($blocks as $i => $block) {
            $flags = ($i === $last ? Http2Frame::END_HEADERS : 0)
                | ($i === 0 && $endsStream ? Http2Frame::END_STREAM : 0);
            $type = $i === 0 ? Http2Frame::HEADERS : Http2Frame::CONTINUATION;
            $frames .= (new Http2Frame($type, $flags, $streamId, $block))->toBytes();
        }

        return $frames;
    }
}
