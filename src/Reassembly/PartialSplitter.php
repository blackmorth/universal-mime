<?php

declare(strict_types=1);

namespace UniversalMime\Reassembly;

use UniversalMime\Wire\Octets;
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
 * Splits an email too large for a relay into several "message/partial" messages,
 * which PartialReassembler (or any MIME reader) joins back.
 */
#[RFC([
    ['2046', 'Partial Subtype (section 5.2.2)'],
])]
final class PartialSplitter implements MessageSplitterInterface
{
    /** RFC 5322 §2.1.1: a line fits in 998 octets plus CRLF; a fragment must hold one. */
    private const MIN_FRAGMENT_LENGTH = 1000;

    public function __construct(private readonly MessageWriter $writer = new MessageWriter())
    {
    }

    /**
     * @param int $maxFragmentLength octets of the enclosed message per fragment
     * @param ?string $id identifier shared by the fragments; defaults to the Message-ID or a random value
     * @return non-empty-list<Message> the message itself if it fits in one fragment
     */
    public function split(Message $message, int $maxFragmentLength = 64 * 1024, ?string $id = null): array
    {
        if ($maxFragmentLength < self::MIN_FRAGMENT_LENGTH) {
            throw new \InvalidArgumentException('A fragment must be able to hold a 998-octet line.');
        }
        if ($message->startLine !== null) {
            throw new WriteException('Only an email can be split into message/partial.');
        }

        $enclosed = $this->writer->write($message);
        if (\strlen($enclosed) <= $maxFragmentLength) {
            return [$message];
        }
        // RFC 2046 §5.2.2: a message/partial is always 7bit; the content must already be.
        if (!Octets::isSevenBit($enclosed)) {
            throw new WriteException('The message contains 8-bit octets: encode it as base64 or quoted-printable before splitting it.');
        }

        $pieces = $this->pieces($enclosed, $maxFragmentLength);
        $id ??= $this->defaultId($message);
        $outer = array_values(array_filter($message->headers->headers(), static fn (Header $h): bool => !EnclosedHeaders::belongToEnclosedMessage($h)));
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
     * RFC 2046 §5.2.2.1 (1): cuts at line ends only.
     *
     * @return non-empty-list<string>
     */
    private function pieces(string $enclosed, int $maxFragmentLength): array
    {
        $pieces = [];
        $piece = '';
        foreach (preg_split('/(?<=\r\n)/', $enclosed, -1, \PREG_SPLIT_NO_EMPTY) ?: [] as $line) {
            if (\strlen($line) > $maxFragmentLength) {
                throw new WriteException('A line of the message exceeds the fragment size.');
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

    /** The id must be globally unique (§5.2.2): the Message-ID already is. */
    private function defaultId(Message $message): string
    {
        $messageId = Header::bareIdentifier((string) $message->headers->get('Message-ID')?->value);

        return $messageId !== '' ? $messageId : bin2hex(random_bytes(16)) . '@universal-mime.invalid';
    }

}
