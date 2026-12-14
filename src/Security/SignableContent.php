<?php

declare(strict_types=1);

namespace UniversalMime\Security;

use UniversalMime\Attributes\RFC;
use UniversalMime\Exception\WriteException;
use UniversalMime\Model\ContentType;
use UniversalMime\Model\Header;
use UniversalMime\Model\HeaderBag;
use UniversalMime\Model\Message;
use UniversalMime\Model\Part;
use UniversalMime\Model\Body;
use UniversalMime\Writer\MessageWriter;

/**
 * Contenu d'un message, figé dans la forme qui sera signée. Il ne contient que de l'ASCII en
 * lignes courtes : un relais qui convertirait le 8bit en chemin casserait la signature.
 *
 * @internal
 */
#[RFC([
    ['1847', 'Security Multiparts for MIME: multipart/signed'],
    ['8551', 'S/MIME (Transfer Encoding, section 3.1.2)'],
    ['3156', 'PGP/MIME (Content-Transfer-Encoding restrictions, section 3)'],
])]
final class SignableContent
{
    private readonly Part $content;
    public readonly string $bytes;

    public function __construct(private readonly Message $message)
    {
        $this->content = self::toSevenBit($message->content());
        $this->bytes = (new MessageWriter())->writePart($this->content);
    }

    /**
     * Message en multipart/signed : le contenu, puis sa signature.
     */
    public function signedBy(Part $signature, string $digestName): Message
    {
        $type = (new ContentType('multipart', 'signed'))
            ->withParam('protocol', $signature->contentType()->mime())
            ->withParam('micalg', $digestName);
        $signed = new Part($this->content->headers, $this->content->body, $this->content->children, $this->bytes);

        return $this->message->withReplacedContent(new Part(
            new HeaderBag([new Header('Content-Type', $type->toHeaderValue())]),
            Body::fromString(''),
            [$signed, $signature]
        ));
    }

    private static function toSevenBit(Part $part): Part
    {
        if ($part->raw !== null) {
            return $part; // déjà signée : y toucher casserait sa propre signature
        }
        if ($part->children !== []) {
            return new Part(
                $part->headers->without('Content-Transfer-Encoding'),
                $part->body,
                array_map(self::toSevenBit(...), $part->children)
            );
        }

        $encoding = strtolower(trim($part->headers->get('Content-Transfer-Encoding')->value ?? '7bit'));
        if (!\in_array($encoding, ['7bit', '8bit', 'binary'], true)) {
            return $part;
        }

        $contents = $part->body->contents();
        $isCompressed = $part->headers->has('Content-Encoding');
        $isSevenBit = !$isCompressed && !preg_match('/[\x00\x80-\xFF]|[^\r\n]{999}|\r(?!\n)|(?<!\r)\n/', $contents);
        $mime = $part->contentType()->mime();

        if (str_starts_with($mime, 'message/')) {
            if (!$isSevenBit) {
                throw new WriteException("Un {$mime} en 8bit ne peut pas être signé : le joindre en application/octet-stream.");
            }

            return $part;
        }

        // Des relais retirent les espaces en fin de ligne : ils doivent être encodés.
        if ($isSevenBit && !preg_match('/[ \t](?:\r\n|$)/D', $contents)) {
            return $part;
        }

        $safeEncoding = !$isCompressed && str_starts_with($mime, 'text/') ? 'quoted-printable' : 'base64';

        return new Part($part->headers->with('Content-Transfer-Encoding', $safeEncoding), $part->body);
    }
}
