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
 * Accumule les headers, le corps et les trailers d'un message HTTP/2 ou HTTP/3.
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
            throw new ParseException('Headers reçus après les trailers.');
        }

        if ($this->fields !== null) {
            if (!$isLast) {
                throw new ParseException('Trailers reçus avant la fin du message.');
            }
            $this->trailers = HttpFields::readTrailers($fields);

            return;
        }

        $read = HttpFields::read($fields, $this->version);
        $status = $read->startLine->statusCode;

        // Une réponse provisoire (103 Early Hints…) précède la vraie ; elle n'est pas rendue.
        if ($status !== null && $status < 200) {
            if ($isLast) {
                throw new ParseException('Réponse provisoire sans réponse finale.');
            }

            return;
        }

        $this->fields = $read;
    }

    public function addData(string $data): void
    {
        if ($this->fields === null || $this->trailers !== null) {
            throw new ParseException('Corps reçu hors de sa place.');
        }
        if (\strlen($this->body) + \strlen($data) > $this->maxBodyLength) {
            throw new ParseException("Corps de plus de {$this->maxBodyLength} octets.");
        }
        $this->body .= $data;
    }

    public function finish(MessageStreamParser $parser): Message
    {
        if ($this->fields === null) {
            throw new ParseException('Message HTTP sans headers.');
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
     * La longueur annoncée doit être exacte (RFC 9113 §8.1.1). Une réponse à HEAD ou 304
     * l'annonce sans envoyer de corps.
     */
    private function checkContentLength(HttpFields $fields): void
    {
        $length = \strlen($this->body);
        if ($length === 0 && $fields->startLine->statusCode !== null) {
            return;
        }

        foreach ($fields->headers->all('content-length') as $header) {
            if ($header->value !== (string) $length) {
                throw new ParseException('Content-Length ne correspond pas au corps reçu.');
            }
        }
    }
}
