<?php

declare(strict_types=1);

namespace UniversalMime\Rtsp;

use UniversalMime\Attributes\RFC;
use UniversalMime\Exception\ParseException;
use UniversalMime\Model\Message;
use UniversalMime\Parser\MessageStreamParser;
use UniversalMime\Parser\ParserFactory;
use UniversalMime\Parser\Stream\StreamInterface;

/**
 * Reads what an RTSP connection carries, in order: messages, and the binary frames interleaved
 * between them once a transport over the connection is set up. A frame is told from a message
 * by its first octet, "$", which no start-line begins with.
 */
#[RFC([
    ['7826', 'RTSP 2.0: Interleaved Binary Data (section 14)'],
])]
final class RtspConnectionReader
{
    private readonly MessageStreamParser $parser;

    public function __construct(
        private readonly StreamInterface $stream,
        ?MessageStreamParser $parser = null,
    ) {
        $this->parser = $parser ?? ParserFactory::message();
    }

    /**
     * The next message or frame, null at end of stream. A message body must be read before the
     * next call, as on any persistent connection.
     *
     * @throws ParseException if a frame or a message is truncated or malformed
     */
    public function next(): Message|InterleavedFrame|null
    {
        $first = $this->stream->read(1);
        if ($first === null || $first === '') {
            return null;
        }

        if ($first !== InterleavedFrame::MARKER) {
            $this->stream->unshift($first);

            return $this->parser->parse($this->stream);
        }

        $header = $this->readExactly(InterleavedFrame::HEADER_LENGTH - 1);
        $length = (\ord($header[1]) << 8) | \ord($header[2]);

        return new InterleavedFrame(\ord($header[0]), $this->readExactly($length));
    }

    private function readExactly(int $length): string
    {
        $data = '';
        while (\strlen($data) < $length) {
            $read = $this->stream->read($length - \strlen($data));
            if ($read === null || ($read === '' && $this->stream->eof())) {
                throw new ParseException('Truncated interleaved frame.');
            }
            $data .= $read;
        }

        return $data;
    }
}
