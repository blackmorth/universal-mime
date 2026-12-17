<?php

declare(strict_types=1);

namespace UniversalMime\Parser;

use UniversalMime\Attributes\RFC;
use UniversalMime\Encoding\EncodingLayers;
use UniversalMime\Encoding\Transfer\TransferDecoderProvider;
use UniversalMime\Exception\ParseException;
use UniversalMime\Model\Body;
use UniversalMime\Model\HeaderBag;
use UniversalMime\Model\Message;
use UniversalMime\Model\StartLine;
use UniversalMime\Parser\Stream\ChunkedStream;
use UniversalMime\Parser\Stream\MemoryStream;
use UniversalMime\Parser\Stream\LengthLimitedStream;
use UniversalMime\Parser\Stream\StreamInterface;
use UniversalMime\Parser\Stream\StreamReader;
use UniversalMime\Reassembly\MsrpByteRange;
use UniversalMime\Wire\Header\RawHeaderBlock;
use UniversalMime\Wire\Header\RawHeaderLine;

/**
 * Reads a message from a stream. The body is delimited by Transfer-Encoding or
 * Content-Length when there is a start-line, and runs to the end of the stream otherwise.
 */
#[RFC([
    ['5322', 'Internet Message Format'],
    ['7230', 'HTTP Message Syntax (Start-Line)'],
    ['3261', 'SIP Message Format (Start-Line)'],
])]
final class MessageStreamParser implements MessageParserInterface
{
    public function __construct(
        private readonly StartLineParserInterface $startLineParser,
        private readonly HeaderParserInterface $headerParser,
        private readonly TransferDecoderProvider $decoderProvider,
        private readonly MimeParser $mimeParser,
    ) {}

    public function parse(StreamInterface $stream): Message
    {
        return $this->read($stream, null);
    }

    /**
     * Reads the response to a request sent with $requestMethod. Whether it has a body depends on
     * that method, which the response does not repeat: never after HEAD, nor after a successful
     * CONNECT, where the connection becomes a tunnel (RFC 9112 §6.3, 1 and 2).
     */
    public function parseResponse(StreamInterface $stream, string $requestMethod): Message
    {
        return $this->read($stream, $requestMethod);
    }

    private function read(StreamInterface $stream, ?string $requestMethod): Message
    {
        $startLine = $this->readStartLine($stream);
        if ($startLine?->transactionId !== null) {
            $msrp = new MsrpFraming($stream, $startLine->transactionId);

            $headers = $this->headerParser->parse($msrp->headers);

            if (MsrpByteRange::isFragment($headers, $msrp->flag)) {
                return new Message($startLine, $headers, new Body($msrp->body), [], $msrp->flag);
            }

            return $this->build($startLine, $headers, $msrp->body, $msrp->flag);
        }

        $block = $this->readHeaderBlock($stream);
        $headers = $this->headerParser->parse($block);

        if ($startLine === null && \count($headers) === 0 && $block->unfoldedFields() !== []) {
            // Lines that hold no valid header are not a header section but the start of the body,
            // as in Python's email package. Dropping them would lose data, and the body written
            // after an empty line could then be read back as a SIP, RTSP or HTTP message.
            $stream->unshift($block->text());
        }

        if ($startLine?->protocol === 'SIP') {
            $headers = SipCompactForms::expand($headers);
        }

        $chunked = null;
        // An email may carry a Content-Length (mbox), but it delimits nothing there.
        $framed = $startLine === null ? $stream : $this->delimitBody($startLine, $headers, $stream, $requestMethod, $chunked);
        if ($chunked !== null && $headers->has('Trailer')) {
            // The trailers follow the body: a message announcing them (RFC 9110 §6.6.2)
            // is read whole so that they can be part of it.
            $body = new MemoryStream(StreamReader::readAll($framed));
            $trailerBlock = $chunked->trailerBlock();

            return $this->build($startLine, $headers, $body, null, $trailerBlock === null ? null : $this->headerParser->parse($trailerBlock));
        }
        $message = $this->build($startLine, $headers, $framed);

        if ($framed !== $stream && $message->body === null) {
            // The epilogue and the last chunk must be read, otherwise they would be taken
            // for the start of the next message on a persistent connection.
            StreamReader::readAll($framed);
        }

        return $message;
    }

    /**
     * Builds the message from an already delimited body: decodes and splits into parts.
     */
    public function build(
        ?StartLine $startLine,
        HeaderBag $headers,
        StreamInterface $body,
        ?string $msrpFlag = null,
        ?HeaderBag $trailers = null,
    ): Message {
        $decoded = EncodingLayers::ofContent($headers)->decode($body, $this->decoderProvider);

        // Without a boundary, a multipart cannot be split: it stays a simple body.
        $contentType = $headers->contentType();
        if ($contentType?->isMultipart() && $contentType->boundary() !== null) {
            $parts = $this->mimeParser->parse($contentType, $decoded);

            return new Message($startLine, $headers, null, $parts, $msrpFlag, $trailers);
        }

        return new Message($startLine, $headers, new Body($decoded), [], $msrpFlag, $trailers);
    }

    /**
     * Consumes the start-line if the message has one, otherwise leaves the stream intact.
     */
    private function readStartLine(StreamInterface $stream): ?StartLine
    {
        // RFC 9112 §2.2 and RFC 3261 §7.5: empty lines may precede the start-line.
        // In an email, a leading empty line means "no header": it must be put back.
        $skipped = '';
        while (($line = $stream->readLine()) !== null && (new RawHeaderLine($line))->isBlank()) {
            $skipped .= $line;
        }

        if ($line !== null) {
            $startLine = $this->startLineParser->parse($line);
            if ($startLine->protocol !== null) {
                return $startLine;
            }
        }

        $consumed = $skipped . $line;
        if ($consumed !== '') {
            $stream->unshift($consumed);
        }

        return null;
    }

    private function readHeaderBlock(StreamInterface $stream): RawHeaderBlock
    {
        $block = new RawHeaderBlock();

        while (!$block->isComplete() && ($line = $stream->readLine()) !== null) {
            $block->addRawLine($line);
        }

        return $block;
    }

    /**
     * @param-out ?ChunkedStream $chunked the chunked framing, when there is one
     */
    private function delimitBody(StartLine $startLine, HeaderBag $headers, StreamInterface $stream, ?string $requestMethod, ?ChunkedStream &$chunked): StreamInterface
    {
        // RFC 9112 §6.3 (1, 2): these responses never have a body, whatever their headers.
        $status = $startLine->statusCode;
        if ($startLine->protocol === 'HTTP' && $status !== null && (
            $status < 200 || $status === 204 || $status === 304
            || $requestMethod === 'HEAD' || ($requestMethod === 'CONNECT' && $status < 300)
        )) {
            return new LengthLimitedStream($stream, 0);
        }

        // RFC 9112 §6.3: Transfer-Encoding wins over Content-Length.
        if ($headers->has('Transfer-Encoding')) {
            $chunked = EncodingLayers::isChunked($headers) ? new ChunkedStream($stream) : null;
            $framed = $chunked ?? $stream;

            return EncodingLayers::ofTransfer($headers)->decode($framed, $this->decoderProvider);
        }

        $length = $this->contentLength($headers) ?? $this->lengthWhenUndeclared($startLine);

        return $length === null ? $stream : new LengthLimitedStream($stream, $length);
    }

    /**
     * Without Content-Length, an HTTP request (RFC 9112 §6.3, 7) and any RTSP message
     * (RFC 7826 §18.17) have no body: what follows is the next message. An HTTP
     * response runs until close, a SIP message received over UDP to the end of the datagram.
     */
    private function lengthWhenUndeclared(StartLine $startLine): ?int
    {
        return match (true) {
            $startLine->protocol === 'RTSP' => 0,
            $startLine->protocol === 'HTTP' && $startLine->method !== null => 0,
            default => null,
        };
    }

    /**
     * Contradictory lengths are rejected: picking one opens the door to
     * "request smuggling" (RFC 9112 §11.2).
     */
    private function contentLength(HeaderBag $headers): ?int
    {
        $lengths = [];
        foreach ($headers->all('Content-Length') as $header) {
            foreach (explode(',', $header->value) as $length) {
                $length = trim($length);
                if (!preg_match('/^\d{1,18}$/D', $length)) {
                    throw new ParseException('Invalid Content-Length.');
                }
                $lengths[(int) $length] = true;
            }
        }

        if (\count($lengths) > 1) {
            throw new ParseException('Conflicting Content-Length values.');
        }

        return array_key_first($lengths);
    }
}
