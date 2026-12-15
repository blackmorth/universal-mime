<?php

declare(strict_types=1);

namespace UniversalMime\Report;

use UniversalMime\Attributes\RFC;
use UniversalMime\Model\Body;
use UniversalMime\Model\Header;
use UniversalMime\Model\HeaderBag;
use UniversalMime\Model\Message;
use UniversalMime\Model\Part;

/**
 * Avis de remise (DSN) : ce qu'un serveur répond quand un message n'a pas pu être remis,
 * a été retardé ou remis. À poser comme contenu d'un email :
 * $email->toMessage()->withReplacedContent($notification->toPart()).
 */
#[RFC([
    ['3464', 'An Extensible Message Format for Delivery Status Notifications'],
    ['6522', 'The Multipart/Report Media Type'],
])]
final class DeliveryStatusNotification
{
    /**
     * @param string $reportingMta serveur qui rédige l'avis, nom DNS ou "type; nom"
     * @param list<RecipientDeliveryStatus> $recipients
     * @param ?Message $original message concerné, joint à l'avis
     * @param bool $headersOnly ne joindre que ses headers (text/rfc822-headers)
     */
    public function __construct(
        public readonly string $reportingMta,
        public readonly array $recipients,
        public readonly string $humanText,
        public readonly ?Message $original = null,
        public readonly bool $headersOnly = true,
        public readonly ?\DateTimeInterface $arrivalDate = null,
        public readonly ?string $envelopeId = null,
    ) {
        if ($recipients === []) {
            throw new \InvalidArgumentException('Un avis de remise concerne au moins un destinataire (RFC 3464 §2.1).');
        }
    }

    public function toPart(): Part
    {
        $perMessage = array_values(array_filter([
            $this->envelopeId === null ? null : new Header('Original-Envelope-Id', $this->envelopeId),
            new Header('Reporting-MTA', ReportFields::typed($this->reportingMta, 'dns')),
            $this->arrivalDate === null ? null : new Header('Arrival-Date', $this->arrivalDate->format(\DateTimeInterface::RFC2822)),
        ]));
        $blocks = [$perMessage, ...array_map(static fn (RecipientDeliveryStatus $r): array => $r->fields(), $this->recipients)];

        $status = new Part(
            new HeaderBag([new Header('Content-Type', 'message/delivery-status')]),
            Body::fromString(ReportFields::blocks($blocks))
        );

        return ReportFields::report('delivery-status', $this->humanText, $status, $this->original, $this->headersOnly);
    }
}
