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
 * Recolle les requêtes SEND d'un même message. Les morceaux peuvent arriver dans le
 * désordre ou se recouvrir. Une instance par session MSRP.
 */
#[RFC([
    ['4975', 'Message Session Relay Protocol: Receiving Requests (section 7.3)'],
])]
final class MsrpReassembler
{
    private readonly MessageStreamParser $parser;

    /** @var array<string, MsrpAssembly> */
    private array $pending = [];

    /**
     * Les deux bornes protègent la mémoire : c'est l'émetteur qui choisit les tailles.
     */
    public function __construct(
        private readonly int $maxMessageLength = 64 * 1024 * 1024,
        private readonly int $maxPendingMessages = 100,
        ?MessageStreamParser $parser = null,
    ) {
        $this->parser = $parser ?? ParserFactory::message();
    }

    /**
     * Rend le message complet, ou null s'il manque des morceaux. Les messages non
     * découpés, les réponses et les autres méthodes sont rendus tels quels.
     */
    public function add(Message $message): ?Message
    {
        $flag = $message->msrpFlag ?? '$';
        if ($message->startLine?->method !== 'SEND' || !MsrpByteRange::isFragment($message->headers, $flag)) {
            return $message;
        }

        $messageId = $message->headers->get('Message-ID')?->value;
        if ($messageId === null) {
            throw new ParseException('Chunk MSRP sans Message-ID.');
        }

        // Préfixe : PHP convertirait en entier une clé numérique.
        $key = '$' . $messageId;

        if ($flag === '#') {
            unset($this->pending[$key]);

            return null;
        }

        if (!isset($this->pending[$key]) && \count($this->pending) >= $this->maxPendingMessages) {
            throw new ParseException('Trop de messages MSRP incomplets.');
        }

        $assembly = $this->pending[$key] ??= new MsrpAssembly($message, $this->maxMessageLength);
        $assembly->write(
            MsrpByteRange::of($message->headers)->start,
            $message->body?->contents() ?? '',
            $flag === '$'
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
            '$'
        );
    }
}
