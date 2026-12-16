<?php

declare(strict_types=1);

namespace UniversalMime\Reassembly;

use UniversalMime\Attributes\RFC;
use UniversalMime\Exception\ParseException;
use UniversalMime\Model\Message;
use UniversalMime\Parser\MessageStreamParser;
use UniversalMime\Parser\ParserFactory;
use UniversalMime\Parser\Stream\MemoryStream;

/**
 * Joins back the SEND requests of a single message. Pieces may arrive out of
 * order or overlap. One instance per MSRP session.
 */
#[RFC([
    ['4975', 'Message Session Relay Protocol: Receiving Requests (section 7.3)'],
])]
final class MsrpReassembler implements MessageReassemblerInterface
{
    private readonly MessageStreamParser $parser;

    /** @var array<string, MsrpAssembly> */
    private array $pending = [];

    /**
     * Both limits protect memory: the sender chooses the sizes.
     */
    public function __construct(
        private readonly int $maxMessageLength = 64 * 1024 * 1024,
        private readonly int $maxPendingMessages = 100,
        ?MessageStreamParser $parser = null,
    ) {
        $this->parser = $parser ?? ParserFactory::message();
    }

    /** Responses and methods other than SEND are also returned as is. */
    public function add(Message $message): ?Message
    {
        $flag = $message->msrpFlag ?? '$';
        if ($message->startLine?->method !== 'SEND' || !MsrpByteRange::isFragment($message->headers, $flag)) {
            return $message;
        }

        $messageId = $message->headers->get('Message-ID')?->value;
        if ($messageId === null) {
            throw new ParseException('MSRP chunk without a Message-ID.');
        }

        // Prefix: PHP would turn a numeric key into an integer.
        $key = '$' . $messageId;

        if ($flag === '#') {
            unset($this->pending[$key]);

            return null;
        }

        if (!isset($this->pending[$key]) && \count($this->pending) >= $this->maxPendingMessages) {
            throw new ParseException('Too many incomplete MSRP messages.');
        }

        $assembly = $this->pending[$key] ??= new MsrpAssembly($message, $this->maxMessageLength);
        $assembly->write(
            MsrpByteRange::of($message->headers)->start,
            $message->body?->contents() ?? '',
            $flag === '$',
        );

        if (!$assembly->isComplete()) {
            return null;
        }

        unset($this->pending[$key]);
        $contents = $assembly->contents();
        $length = \strlen($contents);

        return $this->parser->build(
            $assembly->firstChunk->startLine,
            $assembly->firstChunk->headers->with('Byte-Range', "1-{$length}/{$length}"),
            new MemoryStream($contents),
            '$',
        );
    }
}
