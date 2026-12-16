<?php

declare(strict_types=1);

namespace UniversalMime\Http;

use UniversalMime\Attributes\RFC;
use UniversalMime\Exception\ParseException;
use UniversalMime\Http\Compression\QpackDecoder;
use UniversalMime\Model\Message;
use UniversalMime\Parser\MessageStreamParser;
use UniversalMime\Parser\ParserFactory;

/**
 * Reads HTTP/3 messages. The QUIC transport and its encryption are left to the caller, who
 * supplies the content of each stream. One instance per connection direction.
 */
#[RFC([
    ['9114', 'HTTP/3'],
])]
final class Http3Reader
{
    private readonly MessageStreamParser $parser;

    /**
     * @param QpackDecoder $qpack keep it to feed it the QPACK encoder stream, if a
     *                            dynamic table was announced
     */
    public function __construct(
        private readonly QpackDecoder $qpack = new QpackDecoder(),
        private readonly int $maxBodyLength = 64 * 1024 * 1024,
        ?MessageStreamParser $parser = null,
    ) {
        $this->parser = $parser ?? ParserFactory::message();
    }

    /**
     * @param string $bytes complete content of one direction of a request stream
     * @return ?Message null if QPACK entries are still missing: call again with the same
     *                  octets after QpackDecoder::feedEncoderStream()
     */
    public function read(int $streamId, string $bytes): ?Message
    {
        $frames = [];
        foreach (Http3Frame::readAll($bytes) as $frame) {
            if (\in_array($frame->type, Http3Frame::FORBIDDEN_ON_REQUEST_STREAM, true)) {
                throw new ParseException('HTTP/3 frame forbidden on a request stream.');
            }
            // Other types, PUSH_PROMISE included, carry nothing of the message.
            if ($frame->type === Http3Frame::HEADERS || $frame->type === Http3Frame::DATA) {
                $frames[] = $frame;
            }
        }

        // Check everything before decoding: each block read is acknowledged only once.
        foreach ($frames as $frame) {
            if ($frame->type === Http3Frame::HEADERS && $this->qpack->isBlocked($frame->payload)) {
                return null;
            }
        }

        $exchange = new HttpExchange('3', $this->maxBodyLength);
        $last = \count($frames) - 1;
        foreach ($frames as $i => $frame) {
            if ($frame->type === Http3Frame::HEADERS) {
                $exchange->addFields($this->qpack->decode($streamId, $frame->payload), $i === $last);
            } else {
                $exchange->addData($frame->payload);
            }
        }

        return $exchange->finish($this->parser);
    }
}
