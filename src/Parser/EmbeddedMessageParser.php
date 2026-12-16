<?php

declare(strict_types=1);

namespace UniversalMime\Parser;

use UniversalMime\Model\Entity;
use UniversalMime\Attributes\RFC;
use UniversalMime\Model\Body;
use UniversalMime\Model\CpimMessage;
use UniversalMime\Model\HeaderBag;
use UniversalMime\Model\Message;
use UniversalMime\Model\Part;
use UniversalMime\Parser\Stream\MemoryStream;
use UniversalMime\Parser\Stream\StreamInterface;
use UniversalMime\Wire\Header\RawHeaderBlock;
use UniversalMime\Wire\Header\RawHeaderLine;

/**
 * Ouvre un message contenu dans un autre. À la demande et non pendant la lecture, pour
 * garder le corps d'origine intact et ne pas payer une analyse inutile.
 */
#[RFC([
    ['2046', 'Message Media Type (section 5.2)'],
    ['3462', 'text/rfc822-headers'],
    ['3464', 'message/delivery-status'],
    ['3862', 'message/cpim'],
])]
final class EmbeddedMessageParser
{
    private const WHOLE_MESSAGES = [
        'message/rfc822',
        'message/global',
        'message/global-headers',
        'message/news',
        'message/http',
        'message/sip',
        'message/sipfrag',
        'message/external-body',
        'message/disposition-notification',
        'message/global-disposition-notification',
        'text/rfc822-headers',
    ];

    private const DELIVERY_STATUSES = ['message/delivery-status', 'message/global-delivery-status'];

    public function __construct(
        private readonly MessageParserInterface $messageParser,
        private readonly HeaderParserInterface $headerParser,
        private readonly MimeParser $mimeParser,
    ) {
    }

    /**
     * Null si le contenu n'est pas un message.
     */
    public function open(Entity $container): Message|CpimMessage|null
    {
        $type = $container->contentType()->mime();
        $contents = $container->body()?->contents();

        return match (true) {
            $contents === null => null,
            $type === 'message/cpim' => $this->cpim($contents),
            \in_array($type, self::DELIVERY_STATUSES, true) => $this->deliveryStatus($contents),
            \in_array($type, self::WHOLE_MESSAGES, true) => $this->messageParser->parse(new MemoryStream($contents)),
            default => null,
        };
    }

    public function cpim(string $contents): CpimMessage
    {
        $stream = new MemoryStream($contents);
        $headers = $this->readHeaders($stream);

        return new CpimMessage($headers, $this->mimeParser->parseEntity($stream));
    }

    /**
     * Un groupe de headers pour le message, puis un par destinataire, rendu comme une partie.
     */
    private function deliveryStatus(string $contents): Message
    {
        $stream = new MemoryStream($contents);
        $headers = $this->readHeaders($stream);

        $recipients = [];
        while (!$stream->eof()) {
            $recipient = $this->readHeaders($stream);
            if (\count($recipient) > 0) {
                $recipients[] = new Part($recipient, Body::fromString(''));
            }
        }

        return new Message(null, $headers, null, $recipients);
    }

    private function readHeaders(StreamInterface $stream): HeaderBag
    {
        $block = new RawHeaderBlock();
        while (!$block->isComplete() && ($line = $stream->readLine()) !== null) {
            $block->addLine(new RawHeaderLine($line));
        }

        return $this->headerParser->parse($block);
    }
}
