<?php

declare(strict_types=1);

namespace UniversalMime\Model;

use UniversalMime\Attributes\RFC;

#[RFC([
    ['5322', 'Internet Message Format (Header Fields)'],
])]
final class Header
{
    /**
     * Names already met, with their lowercase form: headers read from a stream share these
     * strings instead of each keeping a copy (a million "Via" or "Call-ID" for 140 000 SIP
     * messages). Bounded, since names come from the network.
     *
     * @var array<string, string>
     */
    private static array $sharedNames = [];

    /** @var array<string, string> */
    private static array $lowerNames = [];

    private const MAX_REMEMBERED_NAMES = 1024;
    /** RFC 5322 §3.6.8 ftext: printable ASCII except ":". */
    private const NAME_CHARACTERS = '!"#$%&\'()*+,-./0123456789;<=>?@ABCDEFGHIJKLMNOPQRSTUVWXYZ[\]^_`abcdefghijklmnopqrstuvwxyz{|}~';

    private const ADDRESS_HEADERS = [
        'from', 'sender', 'reply-to', 'to', 'cc', 'bcc',
        'resent-from', 'resent-sender', 'resent-to', 'resent-cc', 'resent-bcc',
        'disposition-notification-to',
    ];

    public function __construct(
        public readonly string $name,    // canonical name, ex: "Content-Type"
        public readonly string $value,   // unfolded, raw
    ) {}

    public function lowerName(): string
    {
        return self::$lowerNames[$this->name] ?? self::lowercase($this->name);
    }

    /**
     * @internal used by the header parser
     */
    public static function sharedName(string $name): string
    {
        return self::$sharedNames[$name] ?? self::remember($name)[0];
    }

    private static function lowercase(string $name): string
    {
        return self::remember($name)[1];
    }

    /**
     * @return array{string, string} the shared name and its lowercase form
     */
    private static function remember(string $name): array
    {
        if (\count(self::$sharedNames) >= self::MAX_REMEMBERED_NAMES) {
            self::$sharedNames = [];
            self::$lowerNames = [];
        }

        return [self::$sharedNames[$name] = $name, self::$lowerNames[$name] = strtolower($name)];
    }

    /**
     * RFC 5322 §3.6.8: any printable ASCII character except ":" ("imdn.Message-ID", "X_Foo"…).
     */
    public static function isValidName(string $name): bool
    {
        return $name !== '' && strspn($name, self::NAME_CHARACTERS) === \strlen($name);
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
        return \in_array(self::$lowerNames[$name] ?? self::lowercase($name), self::ADDRESS_HEADERS, true);
    }
}
