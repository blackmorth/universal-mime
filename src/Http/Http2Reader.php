<?php

declare(strict_types=1);

namespace UniversalMime\Http;

use UniversalMime\Attributes\RFC;
use UniversalMime\Exception\ParseException;
use UniversalMime\Http\Compression\HpackDecoder;
use UniversalMime\Parser\MessageStreamParser;
use UniversalMime\Parser\ParserFactory;

/**
 * Extrait les messages d'un sens d'une connexion HTTP/2, après TLS. Une instance par sens.
 *
 * Ne gère pas la connexion elle-même : contrôle de flux, PING, SETTINGS et priorités sont
 * ignorés. Après une ParseException, la compression est désynchronisée : fermer la connexion.
 */
#[RFC([
    ['9113', 'HTTP/2'],
])]
final class Http2Reader
{
    private readonly HpackDecoder $hpack;
    private readonly MessageStreamParser $parser;

    private string $buffer = '';
    private bool $isPrefaceChecked = false;

    /** @var array<int, HttpExchange> messages en cours, par flux */
    private array $exchanges = [];

    /** HEADERS ou PUSH_PROMISE dont la suite (CONTINUATION) est attendue. */
    private ?Http2Frame $openBlock = null;
    private string $openBlockBytes = '';

    /**
     * Les bornes protègent la mémoire. Les deux premières doivent correspondre aux SETTINGS
     * annoncés à l'autre côté.
     */
    public function __construct(
        private readonly int $maxFrameSize = 16384,
        int $headerTableSize = 4096,
        private readonly int $maxHeaderListSize = 262144,
        private readonly int $maxBodyLength = 64 * 1024 * 1024,
        private readonly int $maxConcurrentStreams = 100,
        ?MessageStreamParser $parser = null,
    ) {
        $this->hpack = new HpackDecoder($headerTableSize, $maxHeaderListSize);
        $this->parser = $parser ?? ParserFactory::message();
    }

    /**
     * Reçoit des octets, découpés n'importe où, et rend les messages terminés.
     *
     * @return list<ReceivedMessage>
     */
    public function feed(string $bytes): array
    {
        $this->buffer .= $bytes;
        if (!$this->skipPreface()) {
            return [];
        }

        $messages = [];
        $offset = 0;

        while (($frame = $this->frameAt($offset)) !== null) {
            $offset += Http2Frame::HEADER_LENGTH + \strlen($frame->payload);
            $message = $this->receive($frame);
            if ($message !== null) {
                $messages[] = $message;
            }
        }
        $this->buffer = substr($this->buffer, $offset);

        return $messages;
    }

    /**
     * Vrai si la connexion peut se fermer ici sans couper un message.
     */
    public function isIdle(): bool
    {
        return $this->buffer === '' && $this->exchanges === [] && $this->openBlock === null;
    }

    /**
     * Le client commence par un texte fixe, le serveur directement par ses trames.
     */
    private function skipPreface(): bool
    {
        if ($this->isPrefaceChecked) {
            return true;
        }

        $length = min(\strlen($this->buffer), \strlen(Http2Writer::PREFACE));
        if (substr($this->buffer, 0, $length) === substr(Http2Writer::PREFACE, 0, $length)) {
            if ($length < \strlen(Http2Writer::PREFACE)) {
                return false;
            }
            $this->buffer = substr($this->buffer, $length);
        }

        return $this->isPrefaceChecked = true;
    }

    private function frameAt(int $offset): ?Http2Frame
    {
        if (\strlen($this->buffer) - $offset < Http2Frame::HEADER_LENGTH) {
            return null;
        }

        $length = $this->uint32("\0" . substr($this->buffer, $offset, 3));
        if ($length > $this->maxFrameSize) {
            throw new ParseException("Trame HTTP/2 de plus de {$this->maxFrameSize} octets.");
        }
        if (\strlen($this->buffer) - $offset < Http2Frame::HEADER_LENGTH + $length) {
            return null;
        }

        return new Http2Frame(
            \ord($this->buffer[$offset + 3]),
            \ord($this->buffer[$offset + 4]),
            $this->uint32(substr($this->buffer, $offset + 5, 4)) & 0x7FFFFFFF,
            substr($this->buffer, $offset + Http2Frame::HEADER_LENGTH, $length)
        );
    }

    private function receive(Http2Frame $frame): ?ReceivedMessage
    {
        if ($this->openBlock !== null) {
            if ($frame->type !== Http2Frame::CONTINUATION || $frame->streamId !== $this->openBlock->streamId) {
                throw new ParseException('Bloc de headers HTTP/2 interrompu par une autre trame.');
            }

            return $this->continueBlock($this->openBlock, $frame->payload, $frame->has(Http2Frame::END_HEADERS));
        }

        $belongsToStream = [Http2Frame::DATA, Http2Frame::HEADERS, Http2Frame::PUSH_PROMISE, Http2Frame::RST_STREAM];
        if ($frame->streamId === 0 && \in_array($frame->type, $belongsToStream, true)) {
            throw new ParseException('Trame HTTP/2 de message sans flux.');
        }

        switch ($frame->type) {
            case Http2Frame::DATA:
                return $this->data($frame);

            case Http2Frame::HEADERS:
                $block = $this->withoutPadding($frame);
                if ($frame->has(Http2Frame::PRIORITY)) {
                    $block = $this->skip($block, 5);
                }

                return $this->continueBlock($frame, $block, $frame->has(Http2Frame::END_HEADERS));

            case Http2Frame::PUSH_PROMISE:
                return $this->continueBlock($frame, $this->withoutPadding($frame), $frame->has(Http2Frame::END_HEADERS));

            case Http2Frame::RST_STREAM:
                unset($this->exchanges[$frame->streamId]);

                return null;

            case Http2Frame::CONTINUATION:
                throw new ParseException('Suite de headers HTTP/2 sans début.');

            default:
                // Gestion de connexion et extensions inconnues (RFC 9113 §5.5).
                return null;
        }
    }

    private function data(Http2Frame $frame): ?ReceivedMessage
    {
        $data = $this->withoutPadding($frame);

        // Flux annulé : l'émetteur ne le savait pas encore.
        $exchange = $this->exchanges[$frame->streamId] ?? null;
        if ($exchange === null) {
            return null;
        }
        $exchange->addData($data);

        return $frame->has(Http2Frame::END_STREAM) ? $this->finish($frame->streamId, $exchange) : null;
    }

    private function continueBlock(Http2Frame $start, string $bytes, bool $isComplete): ?ReceivedMessage
    {
        $this->openBlock = $start;
        $this->openBlockBytes .= $bytes;

        // Une suite infinie de CONTINUATION remplirait la mémoire avant toute décompression.
        if (\strlen($this->openBlockBytes) > $this->maxHeaderListSize) {
            throw new ParseException("Headers de plus de {$this->maxHeaderListSize} octets.");
        }
        if (!$isComplete) {
            return null;
        }

        $block = $this->openBlockBytes;
        $this->openBlock = null;
        $this->openBlockBytes = '';

        return $start->type === Http2Frame::PUSH_PROMISE ? $this->promise($block) : $this->headers($start, $block);
    }

    private function headers(Http2Frame $start, string $block): ?ReceivedMessage
    {
        $fields = $this->hpack->decode($block);

        if (!isset($this->exchanges[$start->streamId]) && \count($this->exchanges) >= $this->maxConcurrentStreams) {
            throw new ParseException('Trop de flux HTTP/2 ouverts.');
        }

        $exchange = $this->exchanges[$start->streamId] ??= new HttpExchange('2', $this->maxBodyLength);
        $isLast = $start->has(Http2Frame::END_STREAM);
        $exchange->addFields($fields, $isLast);

        return $isLast ? $this->finish($start->streamId, $exchange) : null;
    }

    private function promise(string $block): ReceivedMessage
    {
        $streamId = $this->uint32(substr($block, 0, 4)) & 0x7FFFFFFF;

        $exchange = new HttpExchange('2', 0);
        $exchange->addFields($this->hpack->decode($this->skip($block, 4)), true);

        return new ReceivedMessage($streamId, $exchange->finish($this->parser), true);
    }

    private function finish(int $streamId, HttpExchange $exchange): ReceivedMessage
    {
        unset($this->exchanges[$streamId]);

        return new ReceivedMessage($streamId, $exchange->finish($this->parser));
    }

    private function withoutPadding(Http2Frame $frame): string
    {
        if (!$frame->has(Http2Frame::PADDED)) {
            return $frame->payload;
        }

        $content = $this->skip($frame->payload, 1);
        $padding = \ord($frame->payload[0]);
        if ($padding > \strlen($content)) {
            throw new ParseException('Remplissage HTTP/2 plus long que la trame.');
        }

        return substr($content, 0, \strlen($content) - $padding);
    }

    private function skip(string $bytes, int $length): string
    {
        return \strlen($bytes) < $length
            ? throw new ParseException('Trame HTTP/2 trop courte.')
            : substr($bytes, $length);
    }

    private function uint32(string $bytes): int
    {
        if (\strlen($bytes) !== 4) {
            throw new ParseException('Trame HTTP/2 trop courte.');
        }

        return \ord($bytes[0]) << 24 | \ord($bytes[1]) << 16 | \ord($bytes[2]) << 8 | \ord($bytes[3]);
    }
}
