<?php

declare(strict_types=1);

namespace UniversalMime\Http\Compression;

use UniversalMime\Attributes\RFC;
use UniversalMime\Exception\ParseException;
use UniversalMime\Model\Header;

/**
 * Recent fields, remembered on both sides of the connection. Each entry keeps the absolute
 * index of its insertion; the oldest are evicted when space runs out.
 *
 * @internal
 */
#[RFC([
    ['7541', 'HPACK: Dynamic Table Management (section 4)'],
    ['9204', 'QPACK: Dynamic Table (section 3.2)'],
])]
final class DynamicTable
{
    /** Fixed cost of an entry, set by both RFCs. */
    private const ENTRY_OVERHEAD = 32;

    /** @var array<int, Header> by absolute index */
    private array $entries = [];

    private int $insertedCount = 0;
    private int $oldestIndex = 0;
    private int $size = 0;

    public function __construct(private int $capacity)
    {
    }

    public static function sizeOf(Header $field): int
    {
        return \strlen($field->name) + \strlen($field->value) + self::ENTRY_OVERHEAD;
    }

    public function insertedCount(): int
    {
        return $this->insertedCount;
    }

    public function capacity(): int
    {
        return $this->capacity;
    }

    public function resize(int $capacity): void
    {
        $this->capacity = $capacity;
        $this->evictDownTo($capacity);
    }

    /**
     * An entry larger than the table empties it without entering (RFC 7541 §4.4).
     */
    public function insert(Header $field): void
    {
        $size = self::sizeOf($field);
        $this->evictDownTo($this->capacity - $size);

        if ($size <= $this->capacity) {
            $this->entries[$this->insertedCount++] = $field;
            $this->size += $size;
        }
    }

    public function get(int $absoluteIndex): Header
    {
        return $this->entries[$absoluteIndex]
            ?? throw new ParseException('Reference to an entry missing from the dynamic table.');
    }

    private function evictDownTo(int $size): void
    {
        while ($this->size > max(0, $size)) {
            $this->size -= self::sizeOf($this->entries[$this->oldestIndex]);
            unset($this->entries[$this->oldestIndex++]);
        }
    }
}
