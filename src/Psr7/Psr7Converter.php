<?php

declare(strict_types=1);

namespace UniversalMime\Psr7;

use Psr\Http\Message\MessageInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamFactoryInterface;
use UniversalMime\Attributes\RFC;
use UniversalMime\Http\OutgoingMessage;
use UniversalMime\Model\Header;
use UniversalMime\Model\HeaderBag;
use UniversalMime\Model\Message;
use UniversalMime\Model\StartLine;
use UniversalMime\Parser\MessageStreamParser;
use UniversalMime\Parser\ParserFactory;
use UniversalMime\Parser\Stream\MemoryStream;
use UniversalMime\Writer\MessageWriter;

/**
 * Converts HTTP messages to and from PSR-7, built with the application's PSR-17 factories
 * (nyholm/psr7, guzzlehttp/psr7, laminas-diactoros…), so that a parsed message can be sent with any
 * PSR-18 client, or a PSR-7 message read with this library.
 *
 * A PSR-7 body is the content as sent, with its Content-Encoding (gzip…) but without transfer
 * framing (chunked): here the body is decoded and its parts split.
 */
#[RFC([
    ['9110', 'HTTP Semantics'],
    ['9112', 'HTTP/1.1 (message format)'],
])]
final class Psr7Converter
{
    private readonly MessageStreamParser $parser;

    /**
     * @param ?MessageStreamParser $parser to decode other encodings, or with other ceilings (ParserFactory::message())
     */
    public function __construct(
        private readonly RequestFactoryInterface $requests,
        private readonly ResponseFactoryInterface $responses,
        private readonly StreamFactoryInterface $streams,
        private readonly MessageWriter $writer = new MessageWriter(),
        ?MessageStreamParser $parser = null,
    ) {
        $this->parser = $parser ?? ParserFactory::message();
    }

    /**
     * @param string $scheme for a target in origin form ("/path"), which names no scheme: HTTP/2 and
     *                       HTTP/3 requests carry their own
     *
     * @throws \InvalidArgumentException if the message is not an HTTP request
     */
    public function toPsrRequest(Message $message, string $scheme = 'https'): RequestInterface
    {
        $startLine = $message->startLine;
        if ($startLine?->protocol !== 'HTTP' || $startLine->method === null || $startLine->target === null) {
            throw new \InvalidArgumentException('Not an HTTP request.');
        }
        $host = $message->headers->get('Host')?->value;
        // An absolute URI, so that a client knows where to send it; the target itself is kept.
        $uri = str_starts_with($startLine->target, '/') && $host !== null
            ? ($startLine->scheme ?? $scheme) . '://' . $host . $startLine->target
            : $startLine->target;

        $request = $this->requests->createRequest($startLine->method, $uri)->withRequestTarget($startLine->target);

        return $this->withEntity($request, $message);
    }

    /**
     * @throws \InvalidArgumentException if the message is not an HTTP response
     */
    public function toPsrResponse(Message $message): ResponseInterface
    {
        $startLine = $message->startLine;
        if ($startLine?->protocol !== 'HTTP' || $startLine->statusCode === null) {
            throw new \InvalidArgumentException('Not an HTTP response.');
        }

        return $this->withEntity($this->responses->createResponse($startLine->statusCode, $startLine->reasonPhrase ?? ''), $message);
    }

    public function fromPsr(RequestInterface|ResponseInterface $psr): Message
    {
        $startLine = $psr instanceof RequestInterface
            ? StartLine::request($psr->getMethod(), $psr->getRequestTarget(), 'HTTP', $psr->getProtocolVersion())
            : StartLine::response('HTTP', $psr->getProtocolVersion(), $psr->getStatusCode(), $psr->getReasonPhrase());

        $headers = [];
        foreach ($psr->getHeaders() as $name => $values) {
            foreach ($values as $value) {
                $headers[] = new Header((string) $name, $value);
            }
        }

        return $this->parser->build($startLine, new HeaderBag($headers), new MemoryStream((string) $psr->getBody()));
    }

    /**
     * @template T of MessageInterface
     * @param T $psr
     * @return T
     */
    private function withEntity(MessageInterface $psr, Message $message): MessageInterface
    {
        $entity = OutgoingMessage::entity($message, $this->writer);
        // The PSR-7 client frames the body itself.
        $headers = $entity->headers->without('Transfer-Encoding');

        // Replaced rather than added: a factory may already have set Host from the URI.
        $valuesByName = [];
        foreach ($headers as $header) {
            $valuesByName[$header->lowerName()] ??= [$header->name, []];
            $valuesByName[$header->lowerName()][1][] = $header->value;
        }
        $psr = $psr->withProtocolVersion($message->startLine->version ?? '1.1');
        foreach ($valuesByName as [$name, $values]) {
            $psr = $psr->withHeader($name, $values);
        }

        return $psr->withBody($this->streams->createStream($entity->body));
    }
}
