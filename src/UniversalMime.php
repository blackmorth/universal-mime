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
 * Point d'entrée de la bibliothèque.
 */
final class UniversalMime
{
    /** Sans état : le même parseur sert à tous les messages. */
    private static ?MessageStreamParser $messageParser = null;

    /**
     * Lit un message email, HTTP, SIP, RTSP ou MSRP.
     *
     * @throws ParseException si le cadrage du message est invalide ; avec un corps
     *                        chunked lu à la demande, l'erreur peut survenir à la lecture du corps
     */
    public static function parse(string|StreamInterface $message): Message
    {
        self::$messageParser ??= ParserFactory::message();

        return self::$messageParser->parse(
            \is_string($message) ? new MemoryStream($message) : $message
        );
    }

    /**
     * Une partie s'écrit avec ses seuls headers de contenu : document MHTML, avis à joindre…
     *
     * @throws WriteException si un header ne peut pas être écrit sans danger
     */
    public static function write(Entity $entity): string
    {
        return $entity instanceof Message ? (new MessageWriter())->write($entity) : (new MessageWriter())->writePart($entity->content());
    }

    /**
     * Comme write(), par morceaux à envoyer au fur et à mesure (socket, fichier, Symfony
     * RawMessage) : une pièce jointe StreamedFile n'est jamais chargée en entier.
     *
     * @return iterable<string>
     * @throws WriteException
     */
    public static function writeChunks(Message $message): iterable
    {
        return (new MessageWriter())->writeChunks($message);
    }

    /**
     * Ouvre le message contenu dans une partie ou un autre message : email transféré,
     * message/cpim, message/sip, avis de remise… Null si le contenu n'est pas un message.
     *
     * @throws ParseException
     */
    public static function open(Entity $container): Message|CpimMessage|null
    {
        return ParserFactory::embedded()->open($container);
    }

    /**
     * Écrit un message/sipfrag (RFC 3420) : un sous-ensemble de message SIP, sans rien d'ajouté.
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
