<?php

declare(strict_types=1);

namespace UniversalMime;

use UniversalMime\Encoding\Transfer\TransferEncodingRegistry;
use UniversalMime\Exception\ParseException;
use UniversalMime\Exception\WriteException;
use UniversalMime\Model\Message;
use UniversalMime\Parser\HeaderParser;
use UniversalMime\Parser\MimeParser;
use UniversalMime\Parser\ParserFactory;
use UniversalMime\Parser\Stream\MemoryStream;
use UniversalMime\Parser\Stream\StreamInterface;
use UniversalMime\Writer\MessageWriter;

/**
 * Point d'entrée de la bibliothèque.
 */
final class UniversalMime
{
    /**
     * Lit un message email, HTTP ou SIP.
     *
     * @throws ParseException si le cadrage du message est invalide ; avec un corps
     *                        chunked lu à la demande, l'erreur peut survenir à la lecture du corps
     */
    public static function parse(string|StreamInterface $message): Message
    {
        return ParserFactory::message()->parse(
            is_string($message) ? new MemoryStream($message) : $message
        );
    }

    /**
     * @throws WriteException si un header ne peut pas être écrit sans danger
     */
    public static function write(Message $message): string
    {
        return (new MessageWriter())->write($message);
    }

    public static function defaultParser(): MimeParser
    {
        return new MimeParser(new HeaderParser(), TransferEncodingRegistry::withDefaults());
    }
}
