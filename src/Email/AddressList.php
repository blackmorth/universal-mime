<?php

declare(strict_types=1);

namespace UniversalMime\Email;

use UniversalMime\Attributes\RFC;

/**
 * Contenu d'un header d'adresses : From, To, Cc, Reply-To…
 */
#[RFC([
    ['5322', 'Internet Message Format (Address Specification, section 3.4)'],
    ['6854', 'Group Syntax in From and Sender'],
])]
final class AddressList
{
    /** @var list<Address|AddressGroup> */
    public readonly array $entries;

    public function __construct(Address|AddressGroup ...$entries)
    {
        $this->entries = array_values($entries);
    }

    /**
     * Lit une valeur de header, telle que la rend $headers->get('To')->value.
     */
    public static function parse(string $headerValue): self
    {
        return new self(...(new AddressListParser($headerValue))->parse());
    }

    /**
     * @internal accepte aussi les formes texte, plusieurs adresses par chaîne comprises
     */
    public static function of(Address|AddressGroup|string ...$entries): self
    {
        $list = [];
        foreach ($entries as $entry) {
            array_push($list, ...(\is_string($entry) ? self::parse($entry)->entries : [$entry]));
        }

        return new self(...$list);
    }

    /**
     * Toutes les adresses, celles des groupes comprises.
     *
     * @return list<Address>
     */
    public function addresses(): array
    {
        $addresses = [];
        foreach ($this->entries as $entry) {
            array_push($addresses, ...($entry instanceof AddressGroup ? array_values($entry->members) : [$entry]));
        }

        return $addresses;
    }

    public function isEmpty(): bool
    {
        return $this->entries === [];
    }

    public function with(self $other): self
    {
        return new self(...$this->entries, ...$other->entries);
    }

    public function toHeaderValue(): string
    {
        return implode(', ', array_map(
            static fn (Address|AddressGroup $entry): string => $entry->toHeaderValue(),
            $this->entries
        ));
    }
}
