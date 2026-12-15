<?php

declare(strict_types=1);

namespace UniversalMime\Email;

use UniversalMime\Wire\Octets;
use UniversalMime\Attributes\RFC;
use UniversalMime\Exception\InvalidAddressException;

/**
 * Adresse d'une personne, avec son nom affiché. Les valeurs sont en UTF-8, non encodées.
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
     * @param string $address "alice@example.com" ou "Alice <alice@example.com>"
     */
    public static function parse(string $address): self
    {
        $entries = AddressList::parse($address)->entries;
        if (\count($entries) !== 1 || !$entries[0] instanceof self) {
            throw new InvalidAddressException('Une seule adresse est attendue.');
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
     * Adresse à donner au serveur SMTP : le domaine y est en ASCII (xn--…). Si la partie
     * locale n'est pas ASCII, elle reste en UTF-8 et le serveur doit accepter SMTPUTF8.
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
     * Nom affiché, entre guillemets si besoin. L'encodage RFC 2047 est fait à l'écriture.
     *
     * @internal
     */
    public static function phrase(string $name): string
    {
        $atom = self::ATOM_CHARACTER . '+';

        // "=?" annoncerait un encoded-word que personne n'a voulu.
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
            throw new InvalidAddressException('Le nom affiché contient un caractère de contrôle ou n\'est pas en UTF-8.');
        }
    }

    private function asciiDomain(): string
    {
        $domain = $this->domain();
        if (!Octets::hasEightBit($domain)) {
            return $domain;
        }
        if (!\function_exists('idn_to_ascii')) {
            throw new InvalidAddressException("Le domaine {$domain} demande l'extension intl.");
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
