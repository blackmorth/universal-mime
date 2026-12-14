<?php

declare(strict_types=1);

namespace UniversalMime\Http\Compression;

use UniversalMime\Attributes\RFC;
use UniversalMime\Exception\ParseException;

/**
 * Lit les types de base communs à HPACK et QPACK.
 *
 * @internal
 */
#[RFC([
    ['7541', 'HPACK: Primitive Type Representations (section 5)'],
    ['9204', 'QPACK: Primitives (section 4.1)'],
])]
final class ByteCursor
{
    public int $position = 0;

    public function __construct(private readonly string $bytes)
    {
    }

    public function isAtEnd(): bool
    {
        return $this->position >= \strlen($this->bytes);
    }

    /**
     * Le prochain octet, sans avancer : ses premiers bits disent quel élément suit.
     */
    public function peek(): int
    {
        return $this->isAtEnd() ? throw new TruncatedDataException() : \ord($this->bytes[$this->position]);
    }

    /**
     * Entier dont les premiers bits occupent la fin de l'octet courant.
     */
    public function integer(int $prefixBits): int
    {
        $mask = (1 << $prefixBits) - 1;
        $value = $this->peek() & $mask;
        $this->position++;

        if ($value < $mask) {
            return $value;
        }

        for ($shift = 0; ; $shift += 7) {
            if ($shift > 49) {
                throw new ParseException('Entier compressé trop grand.');
            }
            $octet = $this->peek();
            $this->position++;
            $value += ($octet & 0x7F) << $shift;

            if ($octet < 0x80) {
                return $value;
            }
        }
    }

    /**
     * Chaîne précédée de sa longueur ; le bit avant la longueur annonce le codage Huffman.
     */
    public function string(int $lengthPrefixBits): string
    {
        $isHuffman = ($this->peek() & (1 << $lengthPrefixBits)) !== 0;
        $length = $this->integer($lengthPrefixBits);

        if ($length > \strlen($this->bytes) - $this->position) {
            throw new TruncatedDataException();
        }

        $string = substr($this->bytes, $this->position, $length);
        $this->position += $length;

        return $isHuffman ? HuffmanCode::decode($string) : $string;
    }
}
