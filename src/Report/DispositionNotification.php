<?php

declare(strict_types=1);

namespace UniversalMime\Report;

use UniversalMime\Attributes\RFC;
use UniversalMime\Exception\WriteException;
use UniversalMime\Model\Header;
use UniversalMime\Model\Message;

/**
 * Message disposition notification (MDN): what the reader of a message sends back to whoever asked
 * for it with Disposition-Notification-To.
 */
#[RFC([['8098', 'Message Disposition Notification']])]
final class DispositionNotification extends MultipartReport
{
    /** RFC 8098 §3.2.6.2 */
    private const TYPES = ['displayed', 'deleted', 'dispatched', 'processed'];

    /**
     * @param string $finalRecipient the reader's address, or "type; address"
     * @param string $type displayed, deleted, dispatched or processed
     * @param bool $automatic report sent without any action from the reader (§3.2.6.1)
     */
    public function __construct(
        public readonly string $finalRecipient,
        public readonly ?string $originalMessageId,
        string $humanText,
        public readonly string $type = 'displayed',
        public readonly bool $automatic = false,
        public readonly ?string $reportingUserAgent = null,
        ?Message $original = null,
        bool $headersOnly = true,
    ) {
        if (!\in_array($type, self::TYPES, true)) {
            throw new \InvalidArgumentException("Disposition inconnue : {$type} (RFC 8098 §3.2.6.2).");
        }
        parent::__construct($humanText, $original, $headersOnly);
    }

    /**
     * Report for a received message. The original message provides Original-Message-ID and
     * the address to reply to (recipient of the email that will carry the report).
     */
    public static function answering(Message $original, string $finalRecipient, string $humanText, string $type = 'displayed', bool $automatic = false): self
    {
        if (!$original->headers->has('Disposition-Notification-To')) {
            throw new WriteException('The message did not request a read receipt (Disposition-Notification-To).');
        }

        return new self($finalRecipient, $original->headers->get('Message-ID')?->value, $humanText, $type, $automatic, null, $original);
    }

    protected function reportType(): string
    {
        return 'disposition-notification';
    }

    protected function fieldBlocks(): array
    {
        $mode = $this->automatic ? 'automatic-action/MDN-sent-automatically' : 'manual-action/MDN-sent-manually';

        return [ReportFields::present(
            $this->reportingUserAgent === null ? null : new Header('Reporting-UA', $this->reportingUserAgent),
            new Header('Final-Recipient', ReportFields::typed($this->finalRecipient, 'rfc822')),
            $this->originalMessageId === null ? null : new Header('Original-Message-ID', $this->originalMessageId),
            new Header('Disposition', "{$mode}; {$this->type}"),
        )];
    }
}
