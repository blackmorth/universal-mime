<?php

declare(strict_types=1);

namespace UniversalMime\Report;

use UniversalMime\Attributes\RFC;
use UniversalMime\Exception\WriteException;
use UniversalMime\Model\Body;
use UniversalMime\Model\Header;
use UniversalMime\Model\HeaderBag;
use UniversalMime\Model\Message;
use UniversalMime\Model\Part;

/**
 * Avis de lecture (MDN) : ce que le lecteur d'un message renvoie à qui l'a demandé par
 * Disposition-Notification-To. À poser comme contenu d'un email :
 * $email->toMessage()->withReplacedContent($notification->toPart()).
 */
#[RFC([
    ['8098', 'Message Disposition Notification'],
    ['6522', 'The Multipart/Report Media Type'],
])]
final class DispositionNotification
{
    /** RFC 8098 §3.2.6.2 */
    private const TYPES = ['displayed', 'deleted', 'dispatched', 'processed'];

    /**
     * @param string $finalRecipient adresse du lecteur, ou "type; adresse"
     * @param string $type displayed, deleted, dispatched ou processed
     * @param bool $automatic avis envoyé sans action du lecteur (§3.2.6.1)
     */
    public function __construct(
        public readonly string $finalRecipient,
        public readonly ?string $originalMessageId,
        public readonly string $humanText,
        public readonly string $type = 'displayed',
        public readonly bool $automatic = false,
        public readonly ?string $reportingUserAgent = null,
        public readonly ?Message $original = null,
        public readonly bool $headersOnly = true,
    ) {
        if (!\in_array($type, self::TYPES, true)) {
            throw new \InvalidArgumentException("Disposition inconnue : {$type} (RFC 8098 §3.2.6.2).");
        }
    }

    /**
     * Avis pour un message reçu. Le message d'origine fournit Original-Message-ID et
     * l'adresse à qui répondre (destinataire de l'email qui portera l'avis).
     */
    public static function answering(Message $original, string $finalRecipient, string $humanText, string $type = 'displayed', bool $automatic = false): self
    {
        if (!$original->headers->has('Disposition-Notification-To')) {
            throw new WriteException('Le message n\'a pas demandé d\'avis de lecture (Disposition-Notification-To).');
        }

        return new self($finalRecipient, $original->headers->get('Message-ID')?->value, $humanText, $type, $automatic, null, $original);
    }

    public function toPart(): Part
    {
        $mode = $this->automatic ? 'automatic-action/MDN-sent-automatically' : 'manual-action/MDN-sent-manually';
        $fields = array_values(array_filter([
            $this->reportingUserAgent === null ? null : new Header('Reporting-UA', $this->reportingUserAgent),
            new Header('Final-Recipient', ReportFields::typed($this->finalRecipient, 'rfc822')),
            $this->originalMessageId === null ? null : new Header('Original-Message-ID', $this->originalMessageId),
            new Header('Disposition', "{$mode}; {$this->type}"),
        ]));

        $notification = new Part(
            new HeaderBag([new Header('Content-Type', 'message/disposition-notification')]),
            Body::fromString(ReportFields::blocks([$fields]))
        );

        return ReportFields::report('disposition-notification', $this->humanText, $notification, $this->original, $this->headersOnly);
    }
}
