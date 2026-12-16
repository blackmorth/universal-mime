<?php

declare(strict_types=1);

namespace UniversalMime\Email;

use UniversalMime\Wire\Octets;
use UniversalMime\Attributes\RFC;
use UniversalMime\Exception\InvalidAddressException;

/**
 * A person's address, with their display name. Values are UTF-8, not encoded.
 */
#[RFC([
    ['5322', 'Internet Message Format (Address Specification, section 3.4)'],
    ['5321', 'Simple Mail Transfer Protocol (Size Limits, section 4.5.3.1)'],
    ['6532', 'Internationalized Email Headers'],
])]
final class Address
{
    private const ATOM_CHARACTER = '[A-Za-z0-9!#$%&\'*+\/=?^_`{|}~\x{80}-\x{10FFFF}-]';
    private const LABEL = '[A-Za-z0-9_\x{80}-\x{10FFFF}](?:[A-Za-z0-9_\x{80}-\x{10FFFF}-]*[A-Za-z0-9_\x{80}-\x{10FFFF}])?';

    public function __construct(
        public readonly string $email,
        public readonly string $name = '',
    ) {
        if (!self::isValidEmail($email)) {
            throw new InvalidAddressException('Adresse invalide : ' . json_encode($email, JSON_INVALID_UTF8_SUBSTITUTE));
        }
        self::assertDisplayable($name);
    }

    /**
     * @param string $address "alice@example.com" or "Alice <alice@example.com>"
     */
    public static function parse(string $address): self
    {
        $entries = AddressList::parse($address)->entries;
        if (\count($entries) !== 1 || !$entries[0] instanceof self) {
            throw new InvalidAddressException('A single address is expected.');
        }

        return $entries[0];
    }

    public function localPart(): string
    {
        return substr($this->email, 0, (int) strrpos($this->email, '@'));
    }

    public function domain(): string
    {
        return substr($this->email, (int) strrpos($this->email, '@') + 1);
    }

    /**
     * Address to give the SMTP server: its domain is ASCII (xn--…). If the local
     * part is not ASCII, it stays UTF-8 and the server must accept SMTPUTF8.
     */
    public function toWire(): string
    {
        return $this->localPart() . '@' . $this->asciiDomain();
    }

    public function toHeaderValue(): string
    {
        return $this->name === '' ? $this->toWire() : self::phrase($this->name) . " <{$this->toWire()}>";
    }

    /**
     * Display name, quoted if needed. RFC 2047 encoding is done when writing.
     *
     * @internal
     */
    public static function phrase(string $name): string
    {
        $atom = self::ATOM_CHARACTER . '+';

        // "=?" would announce an encoded-word nobody meant.
        return preg_match("/^{$atom}(?: {$atom})*\$/Du", $name) && !str_contains($name, '=?')
            ? $name
            : '"' . addcslashes($name, '"\\') . '"';
    }

    /**
     * @internal
     */
    public static function assertDisplayable(string $name): void
    {
        if (!preg_match('/^[^\x00-\x1F\x7F]*$/Du', $name)) {
            throw new InvalidAddressException('The display name contains a control character or is not UTF-8.');
        }
    }

    private function asciiDomain(): string
    {
        $domain = $this->domain();
        if (!Octets::hasEightBit($domain)) {
            return $domain;
        }
        if (!\function_exists('idn_to_ascii')) {
            throw new InvalidAddressException("The domain {$domain} requires the intl extension.");
        }

        $ascii = idn_to_ascii($domain, IDNA_NONTRANSITIONAL_TO_ASCII, INTL_IDNA_VARIANT_UTS46);
        if ($ascii === false) {
            throw new InvalidAddressException("Domaine invalide : {$domain}");
        }

        return $ascii;
    }

    private static function isValidEmail(string $email): bool
    {
        $at = strrpos($email, '@');
        if ($at === false || $at > 64 || \strlen($email) - $at - 1 > 255) {
            return false;
        }

        $dotAtom = self::ATOM_CHARACTER . '+(?:\.' . self::ATOM_CHARACTER . '+)*';
        $quoted = '"(?:[^"\\\\\x00-\x1F\x7F]|\\\\[^\x00-\x1F\x7F])*"';
        $domain = self::LABEL . '(?:\.' . self::LABEL . ')*';

        return preg_match("/^(?:{$dotAtom}|{$quoted})\$/Du", substr($email, 0, $at)) === 1
            && preg_match("/^(?:{$domain}|\\[[A-Za-z0-9.:-]+\\])\$/Du", substr($email, $at + 1)) === 1;
    }
}
