<?php

declare(strict_types=1);

namespace UniversalMime\Http\Compression;

use UniversalMime\Attributes\RFC;
use UniversalMime\Exception\ParseException;
use UniversalMime\Model\Header;

/**
 * Champs récents, retenus des deux côtés de la connexion. Chaque entrée garde l'index
 * absolu de son insertion ; les plus anciennes sont évincées quand la place manque.
 *
 * @internal
 */
#[RFC([
    ['7541', 'HPACK: Dynamic Table Management (section 4)'],
    ['9204', 'QPACK: Dynamic Table (section 3.2)'],
])]
final class DynamicTable
{
    /** Coût fixe d'une entrée, imposé par les deux RFC. */
    private const ENTRY_OVERHEAD = 32;

    /** @var array<int, Header> par index absolu */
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
     * Une entrée plus grande que la table la vide sans y entrer (RFC 7541 §4.4).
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
            ?? throw new ParseException('Référence à une entrée absente de la table dynamique.');
    }

    private function evictDownTo(int $size): void
    {
        while ($this->size > max(0, $size)) {
            $this->size -= self::sizeOf($this->entries[$this->oldestIndex]);
            unset($this->entries[$this->oldestIndex++]);
        }
    }
}
