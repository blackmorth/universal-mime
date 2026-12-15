<?php

declare(strict_types=1);

namespace UniversalMime\Reassembly;

use UniversalMime\Attributes\RFC;
use UniversalMime\Exception\WriteException;
use UniversalMime\Model\Body;
use UniversalMime\Model\Message;
use UniversalMime\Model\StartLine;
use UniversalMime\Writer\MessageWriter;

/**
 * Découpe un message MSRP en plusieurs requêtes SEND.
 */
#[RFC([
    ['4975', 'Message Session Relay Protocol: Chunking (section 5.1)'],
])]
final class MsrpChunker implements MessageSplitterInterface
{
    public function __construct(private readonly MessageWriter $writer = new MessageWriter())
    {
    }

    /**
     * @param int $maxBodyLength 2048 : au-delà, un chunk doit pouvoir être interrompu
     * @return non-empty-list<Message>
     */
    public function split(Message $message, int $maxBodyLength = 2048): array
    {
        if ($message->startLine?->method !== 'SEND' || !$message->headers->has('Message-ID')) {
            throw new WriteException('Seule une requête MSRP SEND avec un Message-ID peut être découpée.');
        }
        if ($maxBodyLength < 1) {
            throw new \InvalidArgumentException('La taille des chunks doit être positive.');
        }

        // Encodé avant découpage : Content-Type et Content-Encoding décrivent le message entier.
        $entity = $this->writer->assemble($message);
        $total = \strlen($entity->body);
        $chunks = [];

        for ($offset = 0; $offset === 0 || $offset < $total; $offset += $maxBodyLength) {
            $bytes = substr($entity->body, $offset, $maxBodyLength);
            $end = $offset + \strlen($bytes);
            $isLast = $end === $total;

            // Le corps est complet : il n'y a qu'un chunk, à relire comme un message ordinaire.
            if ($offset === 0 && $isLast) {
                return [new Message(
                    $message->startLine,
                    $entity->headers->with('Byte-Range', "1-{$total}/{$total}"),
                    $message->body,
                    $message->parts,
                    '$'
                )];
            }

            $chunks[] = new Message(
                // Chaque requête est une transaction distincte.
                StartLine::msrpRequest(bin2hex(random_bytes(8)), 'SEND'),
                $entity->headers->with('Byte-Range', ($offset + 1) . "-{$end}/{$total}"),
                Body::fromString($bytes),
                [],
                $isLast ? '$' : '+'
            );
        }

        return $chunks;
    }
}
