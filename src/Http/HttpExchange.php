<?php

declare(strict_types=1);

namespace UniversalMime\Http;

use UniversalMime\Exception\ParseException;
use UniversalMime\Model\Header;
use UniversalMime\Model\HeaderBag;
use UniversalMime\Model\Message;
use UniversalMime\Parser\MessageStreamParser;
use UniversalMime\Parser\Stream\MemoryStream;

/**
 * Accumulates the headers, body and trailers of an HTTP/2 or HTTP/3 message.
 *
 * @internal
 */
final class HttpExchange
{
    private ?HttpFields $fields = null;
    private ?HeaderBag $trailers = null;
    private string $body = '';

    public function __construct(
        private readonly string $version,
        private readonly int $maxBodyLength,
    ) {
    }

    /**
     * @param Header[] $fields
     */
    public function addFields(array $fields, bool $isLast): void
    {
        if ($this->trailers !== null) {
            throw new ParseException('Headers received after the trailers.');
        }

        if ($this->fields !== null) {
            if (!$isLast) {
                throw new ParseException('Trailers received before the end of the message.');
            }
            $this->trailers = HttpFields::readTrailers($fields);

            return;
        }

        $read = HttpFields::read($fields, $this->version);
        $status = $read->startLine->statusCode;

        // An interim response (103 Early Hints…) precedes the real one; it is not returned.
        if ($status !== null && $status < 200) {
            if ($isLast) {
                throw new ParseException('Interim response without a final response.');
            }

            return;
        }

        $this->fields = $read;
    }

    public function addData(string $data): void
    {
        if ($this->fields === null || $this->trailers !== null) {
            throw new ParseException('Body received out of place.');
        }
        if (\strlen($this->body) + \strlen($data) > $this->maxBodyLength) {
            throw new ParseException("Body larger than {$this->maxBodyLength} octets.");
        }
        $this->body .= $data;
    }

    public function finish(MessageStreamParser $parser): Message
    {
        if ($this->fields === null) {
            throw new ParseException('HTTP message without headers.');
        }

        $this->checkContentLength($this->fields);

        return $parser->build(
            $this->fields->startLine,
            $this->fields->headers,
            new MemoryStream($this->body),
            null,
            $this->trailers
        );
    }

    /**
     * The announced length must be exact (RFC 9113 §8.1.1). A response to HEAD or 304
     * announces it without sending a body.
     */
    private function checkContentLength(HttpFields $fields): void
    {
        $length = \strlen($this->body);
        if ($length === 0 && $fields->startLine->statusCode !== null) {
            return;
        }

        foreach ($fields->headers->all('content-length') as $header) {
            if ($header->value !== (string) $length) {
                throw new ParseException('Content-Length does not match the received body.');
            }
        }
    }
}
