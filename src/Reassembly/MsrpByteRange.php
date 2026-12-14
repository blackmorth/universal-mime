<?php

declare(strict_types=1);

namespace UniversalMime\Reassembly;

use UniversalMime\Attributes\RFC;
use UniversalMime\Exception\ParseException;
use UniversalMime\Model\HeaderBag;

/**
 * Position d'un chunk MSRP dans son message. Seul le début est fiable : un envoi peut
 * être interrompu avant la fin annoncée, la longueur reçue fait donc foi.
 */
#[RFC([
    ['4975', 'Message Session Relay Protocol: Chunking (section 5.1)'],
])]
final class MsrpByteRange
{
    private function __construct(public readonly int $start)
    {
    }

    public static function of(HeaderBag $headers): self
    {
        $value = $headers->get('Byte-Range')?->value;
        if ($value === null) {
            return new self(1);
        }

        if (!preg_match('/^(\d{1,15})-(?:\d{1,15}|\*)\/(?:\d{1,15}|\*)$/D', $value, $match) || (int) $match[1] < 1) {
            throw new ParseException('Byte-Range invalide.');
        }

        return new self((int) $match[1]);
    }

    /**
     * Vrai si le message n'est qu'un morceau : son corps ne peut être ni décodé ni découpé
     * en parties avant réassemblage.
     */
    public static function isFragment(HeaderBag $headers, string $flag): bool
    {
        return $flag !== '$' || self::of($headers)->start > 1;
    }
}
