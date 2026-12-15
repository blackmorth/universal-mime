<?php

declare(strict_types=1);

namespace UniversalMime\Reassembly;

use UniversalMime\Attributes\RFC;
use UniversalMime\Exception\WriteException;
use UniversalMime\Model\Body;
use UniversalMime\Model\ContentType;
use UniversalMime\Model\Header;
use UniversalMime\Model\HeaderBag;
use UniversalMime\Model\Message;
use UniversalMime\Model\Parameter;
use UniversalMime\Writer\MessageWriter;

/**
 * Découpe un email trop gros pour un relais en plusieurs messages "message/partial",
 * que PartialReassembler (ou tout lecteur MIME) recolle.
 */
#[RFC([
    ['2046', 'Partial Subtype (section 5.2.2)'],
])]
final class PartialSplitter
{
    /** RFC 5322 §2.1.1 : une ligne tient en 998 octets plus CRLF ; un fragment doit en contenir une. */
    private const MIN_FRAGMENT_LENGTH = 1000;

    public function __construct(private readonly MessageWriter $writer = new MessageWriter())
    {
    }

    /**
     * @param int $maxFragmentLength octets du message enfermé par fragment
     * @param ?string $id identifiant commun aux fragments ; par défaut le Message-ID ou un aléa
     * @return non-empty-list<Message> le message lui-même s'il tient en un fragment
     */
    public function split(Message $message, int $maxFragmentLength = 64 * 1024, ?string $id = null): array
    {
        if ($maxFragmentLength < self::MIN_FRAGMENT_LENGTH) {
            throw new \InvalidArgumentException('Un fragment doit pouvoir contenir une ligne de 998 octets.');
        }
        if ($message->startLine !== null) {
            throw new WriteException('Seul un email se découpe en message/partial.');
        }

        $enclosed = $this->writer->write($message);
        if (\strlen($enclosed) <= $maxFragmentLength) {
            return [$message];
        }
        // RFC 2046 §5.2.2 : un message/partial est toujours en 7bit ; le contenu doit déjà l'être.
        if (preg_match('/[^\x01-\x7F]/', $enclosed)) {
            throw new WriteException('Le message contient des octets 8 bits : encodez-le en base64 ou quoted-printable avant de le découper.');
        }

        $pieces = $this->pieces($enclosed, $maxFragmentLength);
        $id ??= $this->defaultId($message);
        $outer = array_values(array_filter($message->headers->headers(), static fn (Header $h): bool => !self::describesContent($h)));
        $subject = $message->headers->get('Subject')?->value;

        $fragments = [];
        foreach ($pieces as $index => $piece) {
            $number = $index + 1;
            $type = new ContentType('message', 'partial', null, [
                new Parameter('id', $id),
                new Parameter('number', (string) $number),
                new Parameter('total', (string) \count($pieces)),
            ]);
            $headers = new HeaderBag([
                ...$outer,
                ...($subject === null ? [] : [new Header('Subject', "{$subject} (part {$number} of " . \count($pieces) . ')')]),
                new Header('Message-ID', "<{$number}.{$id}>"),
                new Header('MIME-Version', '1.0'),
                new Header('Content-Type', $type->toHeaderValue()),
            ]);
            $fragments[] = new Message(null, $headers, Body::fromString($piece));
        }

        return $fragments;
    }

    /**
     * RFC 2046 §5.2.2.1 (1) : coupe aux fins de ligne seulement.
     *
     * @return non-empty-list<string>
     */
    private function pieces(string $enclosed, int $maxFragmentLength): array
    {
        $pieces = [];
        $piece = '';
        foreach (preg_split('/(?<=\r\n)/', $enclosed, -1, \PREG_SPLIT_NO_EMPTY) ?: [] as $line) {
            if (\strlen($line) > $maxFragmentLength) {
                throw new WriteException('Une ligne du message dépasse la taille d\'un fragment.');
            }
            if (\strlen($piece) + \strlen($line) > $maxFragmentLength) {
                $pieces[] = $piece;
                $piece = '';
            }
            $piece .= $line;
        }
        $pieces[] = $piece;

        return $pieces;
    }

    /** L'id doit être unique au monde (§5.2.2) : le Message-ID l'est déjà. */
    private function defaultId(Message $message): string
    {
        $messageId = trim((string) $message->headers->get('Message-ID')?->value, " \t<>");

        return $messageId !== '' ? $messageId : bin2hex(random_bytes(16)) . '@universal-mime.invalid';
    }

    /** RFC 2046 §5.2.2.1 (2) et (3) : ces headers voyagent dans le message enfermé. */
    private static function describesContent(Header $header): bool
    {
        return str_starts_with($header->lowerName(), 'content-')
            || \in_array($header->lowerName(), ['subject', 'message-id', 'encrypted', 'mime-version'], true);
    }
}
