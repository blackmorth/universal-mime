<?php

declare(strict_types=1);

namespace UniversalMime\Report;

use UniversalMime\Attributes\RFC;
use UniversalMime\Model\Header;
use UniversalMime\Model\Message;

/**
 * Avis de remise (DSN) : ce qu'un serveur répond quand un message n'a pas pu être remis,
 * a été retardé ou remis.
 */
#[RFC([['3464', 'An Extensible Message Format for Delivery Status Notifications']])]
final class DeliveryStatusNotification extends MultipartReport
{
    /**
     * @param string $reportingMta serveur qui rédige l'avis, nom DNS ou "type; nom"
     * @param list<RecipientDeliveryStatus> $recipients
     */
    public function __construct(
        public readonly string $reportingMta,
        public readonly array $recipients,
        string $humanText,
        ?Message $original = null,
        bool $headersOnly = true,
        public readonly ?\DateTimeInterface $arrivalDate = null,
        public readonly ?string $envelopeId = null,
    ) {
        if ($recipients === []) {
            throw new \InvalidArgumentException('Un avis de remise concerne au moins un destinataire (RFC 3464 §2.1).');
        }
        parent::__construct($humanText, $original, $headersOnly);
    }

    protected function reportType(): string
    {
        return 'delivery-status';
    }

    protected function fieldBlocks(): array
    {
        $perMessage = ReportFields::present(
            $this->envelopeId === null ? null : new Header('Original-Envelope-Id', $this->envelopeId),
            new Header('Reporting-MTA', ReportFields::typed($this->reportingMta, 'dns')),
            ReportFields::date('Arrival-Date', $this->arrivalDate),
        );

        return [$perMessage, ...array_map(static fn (RecipientDeliveryStatus $recipient): array => $recipient->fields(), $this->recipients)];
    }
}
