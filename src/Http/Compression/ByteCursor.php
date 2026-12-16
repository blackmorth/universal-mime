<?php

declare(strict_types=1);

namespace UniversalMime\Http\Compression;

use UniversalMime\Attributes\RFC;
use UniversalMime\Exception\ParseException;

/**
 * Reads the basic types shared by HPACK and QPACK.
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
     * The next octet, without advancing: its first bits tell which element follows.
     */
    public function peek(): int
    {
        return $this->isAtEnd() ? throw new TruncatedDataException() : \ord($this->bytes[$this->position]);
    }

    /**
     * Integer whose first bits occupy the end of the current octet.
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
                throw new ParseException('Compressed integer too large.');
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
     * String preceded by its length; the bit before the length announces Huffman coding.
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
