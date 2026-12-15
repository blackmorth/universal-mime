<?php

declare(strict_types=1);

namespace UniversalMime\Report;

use UniversalMime\Attributes\RFC;
use UniversalMime\Model\Header;

/**
 * Sort d'un destinataire dans un avis de remise (RFC 3464 §2.3).
 */
#[RFC([['3464', 'An Extensible Message Format for Delivery Status Notifications']])]
final class RecipientDeliveryStatus
{
    private const ACTIONS = ['failed', 'delayed', 'delivered', 'relayed', 'expanded'];

    /**
     * @param string $finalRecipient adresse, ou "type; adresse" (par défaut "rfc822")
     * @param string $action failed, delayed, delivered, relayed ou expanded (§2.3.3)
     * @param string $status code d'état étendu, ex. "5.1.1" (RFC 3463)
     * @param ?string $diagnosticCode réponse du serveur distant, ex. "smtp; 550 5.1.1 User unknown"
     * @param ?string $remoteMta serveur distant, nom DNS ou "type; nom"
     */
    public function __construct(
        public readonly string $finalRecipient,
        public readonly string $action,
        public readonly string $status,
        public readonly ?string $diagnosticCode = null,
        public readonly ?string $remoteMta = null,
        public readonly ?\DateTimeInterface $lastAttemptDate = null,
        public readonly ?string $originalRecipient = null,
    ) {
        if (!\in_array($action, self::ACTIONS, true)) {
            throw new \InvalidArgumentException("Action inconnue : {$action} (RFC 3464 §2.3.3).");
        }
        // RFC 3464 §2.3.4 : la classe 2, 4 ou 5 dit succès, échec temporaire ou définitif.
        if (!preg_match('/^[245]\.\d{1,3}\.\d{1,3}$/D', $status)) {
            throw new \InvalidArgumentException("Code d'état invalide : {$status} (RFC 3463).");
        }
    }

    /** @return list<Header> */
    public function fields(): array
    {
        return array_values(array_filter([
            $this->originalRecipient === null ? null : new Header('Original-Recipient', ReportFields::typed($this->originalRecipient, 'rfc822')),
            new Header('Final-Recipient', ReportFields::typed($this->finalRecipient, 'rfc822')),
            new Header('Action', $this->action),
            new Header('Status', $this->status),
            $this->remoteMta === null ? null : new Header('Remote-MTA', ReportFields::typed($this->remoteMta, 'dns')),
            $this->diagnosticCode === null ? null : new Header('Diagnostic-Code', ReportFields::typed($this->diagnosticCode, 'smtp')),
            $this->lastAttemptDate === null ? null : new Header('Last-Attempt-Date', $this->lastAttemptDate->format(\DateTimeInterface::RFC2822)),
        ]));
    }
}
