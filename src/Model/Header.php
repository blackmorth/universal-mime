<?php

declare(strict_types=1);

namespace UniversalMime\Model;

use UniversalMime\Attributes\RFC;

#[RFC([
    ['5322', 'Internet Message Format (Header Fields)'],
])]
final class Header
{
    /** Demandé à chaque recherche et à chaque copie d'un HeaderBag. */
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
     * RFC 5322 §3.6.8 : tout caractère ASCII imprimable sauf ":" ("imdn.Message-ID", "X_Foo"…).
     */
    public static function isValidName(string $name): bool
    {
        return preg_match('/^[\x21-\x39\x3B-\x7E]+$/D', $name) === 1;
    }

    /**
     * Header d'email dont la valeur est une liste d'adresses : ses noms ne s'encodent pas
     * comme un texte libre.
     */
    public static function holdsAddresses(string $name): bool
    {
        return \in_array(strtolower($name), self::ADDRESS_HEADERS, true);
    }
}
