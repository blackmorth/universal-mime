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
 * Splits an MSRP message into several SEND requests.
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
     * @param int $maxBodyLength 2048: beyond that, a chunk must be interruptible
     * @return non-empty-list<Message>
     */
    public function split(Message $message, int $maxBodyLength = 2048): array
    {
        if ($message->startLine?->method !== 'SEND' || !$message->headers->has('Message-ID')) {
            throw new WriteException('Only an MSRP SEND request with a Message-ID can be split.');
        }
        if ($maxBodyLength < 1) {
            throw new \InvalidArgumentException('The chunk size must be positive.');
        }

        // Encoded before splitting: Content-Type and Content-Encoding describe the whole message.
        $entity = $this->writer->assemble($message);
        $total = \strlen($entity->body);
        $chunks = [];

        for ($offset = 0; $offset === 0 || $offset < $total; $offset += $maxBodyLength) {
            $bytes = substr($entity->body, $offset, $maxBodyLength);
            $end = $offset + \strlen($bytes);
            $isLast = $end === $total;

            // The body is complete: there is only one chunk, to read back as an ordinary message.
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
                // Each request is a separate transaction.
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
