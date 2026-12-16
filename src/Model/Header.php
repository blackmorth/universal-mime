<?php

declare(strict_types=1);

namespace UniversalMime\Model;

use UniversalMime\Attributes\RFC;

#[RFC([
    ['5322', 'Internet Message Format (Header Fields)'],
])]
final class Header
{
    /** Needed by every lookup and every copy of a HeaderBag. */
    private ?string $lowerName = null;

    private const ADDRESS_HEADERS = [
        'from', 'sender', 'reply-to', 'to', 'cc', 'bcc',
        'resent-from', 'resent-sender', 'resent-to', 'resent-cc', 'resent-bcc',
        'disposition-notification-to',
    ];

    public function __construct(
        public readonly string $name,    // canonical name, ex: "Content-Type"
        public readonly string $value,   // unfolded, raw
    ) {
    }

    public function lowerName(): string
    {
        return $this->lowerName ??= strtolower($this->name);
    }

    /**
     * RFC 5322 §3.6.8: any printable ASCII character except ":" ("imdn.Message-ID", "X_Foo"…).
     */
    public static function isValidName(string $name): bool
    {
        return preg_match('/^[\x21-\x39\x3B-\x7E]+$/D', $name) === 1;
    }

    /**
     * Identifier (msg-id of Message-ID, Content-ID, "start" parameter) without angle brackets or
     * spaces: the form compared by "cid:" and "mid:" URLs (RFC 2392, RFC 5322 §3.6.4).
     */
    public static function bareIdentifier(string $identifier): string
    {
        return trim($identifier, " \t<>");
    }

    /**
     * Email header whose value is an address list: its names are not encoded
     * like free text.
     */
    public static function holdsAddresses(string $name): bool
    {
        return \in_array(strtolower($name), self::ADDRESS_HEADERS, true);
    }
}
