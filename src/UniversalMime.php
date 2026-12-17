<?php

declare(strict_types=1);

namespace UniversalMime;

use UniversalMime\Model\Entity;
use UniversalMime\Encoding\Transfer\TransferEncodingRegistry;
use UniversalMime\Exception\ParseException;
use UniversalMime\Exception\WriteException;
use UniversalMime\Model\CpimMessage;
use UniversalMime\Model\Message;
use UniversalMime\Parser\HeaderParser;
use UniversalMime\Parser\MessageStreamParser;
use UniversalMime\Parser\MimeParser;
use UniversalMime\Parser\ParserFactory;
use UniversalMime\Parser\Stream\MemoryStream;
use UniversalMime\Parser\Stream\StreamInterface;
use UniversalMime\Writer\MessageWriter;

/**
 * Library entry point.
 */
final class UniversalMime
{
    /** Stateless: the same parser serves every message. */
    private static ?MessageStreamParser $messageParser = null;

    /**
     * Reads an email, HTTP, SIP, RTSP or MSRP message.
     *
     * @throws ParseException if the message framing is invalid; with a chunked body
     *                        read on demand, the error may surface while reading the body
     */
    public static function parse(string|StreamInterface $message): Message
    {
        self::$messageParser ??= ParserFactory::message();

        return self::$messageParser->parse(
            \is_string($message) ? new MemoryStream($message) : $message,
        );
    }

    /**
     * Reads an HTTP response, knowing the method of its request: after HEAD, or a successful
     * CONNECT, the response has no body whatever its headers say.
     *
     * @throws ParseException if the message framing is invalid
     */
    public static function parseResponse(string|StreamInterface $response, string $requestMethod): Message
    {
        self::$messageParser ??= ParserFactory::message();

        return self::$messageParser->parseResponse(
            \is_string($response) ? new MemoryStream($response) : $response,
            $requestMethod,
        );
    }

    /**
     * A part is written with its content headers only: MHTML document, report to attach…
     *
     * @throws WriteException if a header cannot be written safely
     */
    public static function write(Entity $entity): string
    {
        return $entity instanceof Message ? (new MessageWriter())->write($entity) : (new MessageWriter())->writePart($entity->content());
    }

    /**
     * Like write(), in chunks to send as they come (socket, file, Symfony
     * RawMessage): a StreamedFile attachment is never loaded whole.
     *
     * @return iterable<string>
     * @throws WriteException
     */
    public static function writeChunks(Message $message): iterable
    {
        return (new MessageWriter())->writeChunks($message);
    }

    /**
     * Opens the message held in a part or another message: forwarded email,
     * message/cpim, message/sip, delivery report… Null if the content is not a message.
     *
     * @throws ParseException
     */
    public static function open(Entity $container): Message|CpimMessage|null
    {
        return ParserFactory::embedded()->open($container);
    }

    /**
     * Writes a message/sipfrag (RFC 3420): a subset of a SIP message, with nothing added.
     *
     * @throws WriteException
     */
    public static function writeSipFragment(Message $fragment): string
    {
        return (new MessageWriter())->writeSipFragment($fragment);
    }

    public static function parseCpim(string $contents): CpimMessage
    {
        return ParserFactory::embedded()->cpim($contents);
    }

    /**
     * @throws WriteException
     */
    public static function writeCpim(CpimMessage $message): string
    {
        return (new MessageWriter())->writeCpim($message);
    }

    public static function defaultParser(): MimeParser
    {
        return new MimeParser(new HeaderParser(), TransferEncodingRegistry::withDefaults());
    }
}
