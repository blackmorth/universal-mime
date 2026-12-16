<?php

declare(strict_types=1);

namespace UniversalMime\Reassembly;

use UniversalMime\Attributes\RFC;
use UniversalMime\Exception\ParseException;
use UniversalMime\Model\Header;
use UniversalMime\Model\HeaderBag;
use UniversalMime\Model\Message;
use UniversalMime\Parser\MessageStreamParser;
use UniversalMime\Parser\ParserFactory;
use UniversalMime\Parser\Stream\MemoryStream;

/**
 * Joins back an email sent as several "message/partial" messages.
 */
#[RFC([
    ['2046', 'Partial Subtype (section 5.2.2)'],
])]
final class PartialReassembler implements MessageReassemblerInterface
{
    private readonly MessageStreamParser $parser;

    /** @var array<string, array<int, Message>> fragments by identifier then number */
    private array $pending = [];

    /** @var array<string, int> */
    private array $totals = [];

    /** @var array<string, int> octets received by identifier */
    private array $lengths = [];

    public function __construct(
        private readonly int $maxMessageLength = 64 * 1024 * 1024,
        private readonly int $maxFragments = 1000,
        private readonly int $maxPendingMessages = 100,
        ?MessageStreamParser $parser = null,
    ) {
        $this->parser = $parser ?? ParserFactory::message();
    }

    public function add(Message $message): ?Message
    {
        $type = $message->contentType();
        if ($type->mime() !== 'message/partial') {
            return $message;
        }

        $id = $type->getParam('id')->value ?? '';
        $number = $this->positive($type->getParam('number')?->value);
        if ($id === '' || $number === null) {
            throw new ParseException('message/partial fragment without a valid "id" or "number".');
        }

        // Prefix: PHP would turn a numeric key into an integer.
        $key = '$' . $id;

        if (!isset($this->pending[$key]) && \count($this->pending) >= $this->maxPendingMessages) {
            throw new ParseException('Trop de messages message/partial incomplets.');
        }

        // Optional, except on the last fragment.
        $total = $this->positive($type->getParam('total')?->value);
        if ($total !== null) {
            if (($this->totals[$key] ?? $total) !== $total) {
                throw new ParseException('Nombres de fragments contradictoires.');
            }
            $this->totals[$key] = $total;
        }
        if ($number > ($this->totals[$key] ?? $this->maxFragments)) {
            throw new ParseException('Fragment number beyond the total.');
        }

        // A fragment received twice counts once.
        if (!isset($this->pending[$key][$number])) {
            $this->lengths[$key] = ($this->lengths[$key] ?? 0) + \strlen($message->body?->contents() ?? '');
            if ($this->lengths[$key] > $this->maxMessageLength) {
                $this->forget($key);

                throw new ParseException("Message larger than {$this->maxMessageLength} octets.");
            }
            $this->pending[$key][$number] = $message;
        }

        if (\count($this->pending[$key]) !== ($this->totals[$key] ?? null)) {
            return null;
        }

        $fragments = $this->pending[$key];
        $this->forget($key);
        ksort($fragments);

        return $this->assemble(array_values($fragments));
    }

    /**
     * The headers of the first fragment are the message's, except those describing the
     * content: those come from the enclosed message (RFC 2046 §5.2.2.1).
     *
     * @param Message[] $fragments
     */
    private function assemble(array $fragments): Message
    {
        $contents = '';
        foreach ($fragments as $fragment) {
            $contents .= $fragment->body?->contents() ?? '';
        }
        $enclosed = $this->parser->parse(new MemoryStream($contents));

        $headers = new HeaderBag([
            ...array_filter($fragments[0]->headers->headers(), fn (Header $h): bool => !EnclosedHeaders::belongToEnclosedMessage($h)),
            ...array_filter($enclosed->headers->headers(), EnclosedHeaders::belongToEnclosedMessage(...)),
        ]);

        return new Message(null, $headers, $enclosed->body, $enclosed->parts);
    }


    private function positive(?string $value): ?int
    {
        if ($value === null || !preg_match('/^[1-9]\d{0,8}$/D', $value)) {
            return null;
        }
        if ((int) $value > $this->maxFragments) {
            throw new ParseException("Message en plus de {$this->maxFragments} fragments : relever maxFragments.");
        }

        return (int) $value;
    }

    private function forget(string $key): void
    {
        unset($this->pending[$key], $this->totals[$key], $this->lengths[$key]);
    }
}
