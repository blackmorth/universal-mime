<?php

declare(strict_types=1);

namespace UniversalMime\Http\Compression;

use UniversalMime\Exception\ParseException;
use UniversalMime\Model\Header;

/**
 * Champs décompressés, dont la taille totale est bornée : quelques octets qui répètent
 * une entrée de la table dynamique peuvent en produire des millions.
 *
 * @internal
 */
final class FieldList
{
    /** @var list<Header> */
    private array $fields = [];

    private int $size = 0;

    public function __construct(private readonly int $maxSize)
    {
    }

    public function add(Header $field): void
    {
        $this->size += DynamicTable::sizeOf($field);
        if ($this->size > $this->maxSize) {
            throw new ParseException("Headers de plus de {$this->maxSize} octets.");
        }
        $this->fields[] = $field;
    }

    /**
     * @return list<Header>
     */
    public function fields(): array
    {
        return $this->fields;
    }
}
