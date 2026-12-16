<?php

declare(strict_types=1);

namespace UniversalMime\Tools\Fuzz;

use UniversalMime\Email\AddressList;
use UniversalMime\Email\MultilingualMessage;
use UniversalMime\Exception\InvalidAddressException;
use UniversalMime\Exception\ParseException;
use UniversalMime\Mhtml\RelatedDocument;
use UniversalMime\Model\Entity;
use UniversalMime\Model\Header;
use UniversalMime\Model\Message;
use UniversalMime\UniversalMime;

/**
 * Asks of a message everything an application would: lazy parts are only reached this way.
 */
final class MessageInspector
{
    private const MAX_DEPTH = 50;

    public function inspect(Entity $entity, int $depth = 0): void
    {
        if ($depth > self::MAX_DEPTH) {
            return;
        }
        $mime = $entity->contentType()->mime();
        $this->read($entity->headers()->contentDisposition()?->filename());
        foreach ($entity->headers() as $header) {
            if (Header::holdsAddresses($header->name)) {
                try {
                    AddressList::parse($header->value)->addresses();
                } catch (InvalidAddressException|ParseException) {
                }
            }
        }
        $entity->body()?->contents();
        if (str_starts_with($mime, 'text/')) {
            $entity->readableText();
        }

        $opened = UniversalMime::open($entity);
        if ($opened instanceof Message) {
            $this->inspect($opened, $depth + 1);
        }
        try {
            if ($mime === 'multipart/related') {
                $document = RelatedDocument::from($entity);
                $document->root();
                $document->resolve('a.png');
                $document->resolve('cid:x');
            }
            if ($mime === 'multipart/multilingual') {
                MultilingualMessage::from($entity)->bestFor(['en']);
            }
        } catch (ParseException) {
        }
        foreach ($entity->bodyParts() as $part) {
            $this->inspect($part, $depth + 1);
        }
    }

    /** Takes what an accessor returns: computing it is the point. */
    private function read(mixed $value): void {}
}
