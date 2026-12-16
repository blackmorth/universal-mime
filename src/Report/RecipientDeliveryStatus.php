<?php

declare(strict_types=1);

namespace UniversalMime\Report;

use UniversalMime\Attributes\RFC;
use UniversalMime\Model\Header;

/**
 * Outcome for one recipient in a delivery report (RFC 3464 §2.3).
 */
#[RFC([['3464', 'An Extensible Message Format for Delivery Status Notifications']])]
final class RecipientDeliveryStatus
{
    private const ACTIONS = ['failed', 'delayed', 'delivered', 'relayed', 'expanded'];

    /**
     * @param string $finalRecipient address, or "type; address" (defaults to "rfc822")
     * @param string $action failed, delayed, delivered, relayed or expanded (§2.3.3)
     * @param string $status extended status code, e.g. "5.1.1" (RFC 3463)
     * @param ?string $diagnosticCode the remote server's response, e.g. "smtp; 550 5.1.1 User unknown"
     * @param ?string $remoteMta remote server, DNS name or "type; name"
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
        // RFC 3464 §2.3.4: class 2, 4 or 5 means success, temporary or permanent failure.
        if (!preg_match('/^[245]\.\d{1,3}\.\d{1,3}$/D', $status)) {
            throw new \InvalidArgumentException("Invalid status code: {$status} (RFC 3463).");
        }
    }

    /** @return list<Header> */
    public function fields(): array
    {
        return ReportFields::present(
            ReportFields::optionalTyped('Original-Recipient', $this->originalRecipient, 'rfc822'),
            new Header('Final-Recipient', ReportFields::typed($this->finalRecipient, 'rfc822')),
            new Header('Action', $this->action),
            new Header('Status', $this->status),
            ReportFields::optionalTyped('Remote-MTA', $this->remoteMta, 'dns'),
            ReportFields::optionalTyped('Diagnostic-Code', $this->diagnosticCode, 'smtp'),
            ReportFields::date('Last-Attempt-Date', $this->lastAttemptDate),
        );
    }
}
