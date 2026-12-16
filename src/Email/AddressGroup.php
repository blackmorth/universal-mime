<?php

declare(strict_types=1);

namespace UniversalMime\Email;

use UniversalMime\Wire\Octets;
use UniversalMime\Attributes\RFC;
use UniversalMime\Exception\InvalidAddressException;

/**
 * Named group, possibly empty: "undisclosed-recipients:;".
 */
#[RFC([
    ['5322', 'Internet Message Format (Group Syntax, section 3.4)'],
])]
final class AddressGroup
{
    /**
     * @param Address[] $members
     */
    public function __construct(
        public readonly string $name,
        public readonly array $members = [],
    ) {
        if (trim($name) === '') {
            throw new InvalidAddressException('An address group must have a name.');
        }
        Address::assertDisplayable($name);
    }

    public function toHeaderValue(): string
    {
        $members = implode(', ', array_map(static fn (Address $address): string => $address->toHeaderValue(), $this->members));

        // RFC 2047 §5: a non-ASCII name, encoded when written, must be separated from the ":" by a space.
        $separator = Octets::hasEightBit($this->name) ? ' :' : ':';

        return Address::phrase($this->name) . $separator . ($members === '' ? '' : ' ' . $members) . ';';
    }
}
