<?php

declare(strict_types=1);

namespace UniversalMime\Http\Compression;

use UniversalMime\Attributes\RFC;
use UniversalMime\Exception\ParseException;
use UniversalMime\Model\Header;

/**
 * Décompresse les headers HTTP/2. Une instance par sens de connexion : chaque bloc
 * modifie la table dont dépendent les suivants, ils doivent tous passer ici, dans l'ordre.
 */
#[RFC([
    ['7541', 'HPACK: Header Compression for HTTP/2'],
])]
final class HpackDecoder
{
    private const STATIC_COUNT = 61;

    private readonly DynamicTable $dynamicTable;

    /**
     * @param int $maxTableSize le SETTINGS_HEADER_TABLE_SIZE annoncé à l'autre côté
     */
    public function __construct(
        private readonly int $maxTableSize = 4096,
        private readonly int $maxHeaderListSize = 262144,
    ) {
        $this->dynamicTable = new DynamicTable(min(4096, $maxTableSize));
    }

    /**
     * @return list<Header>
     */
    public function decode(string $block): array
    {
        $cursor = new ByteCursor($block);
        $fields = new FieldList($this->maxHeaderListSize);
        $isStart = true;

        try {
            while (!$cursor->isAtEnd()) {
                $first = $cursor->peek();

                if (($first & 0xE0) === 0x20) {
                    $this->resize($cursor->integer(5), $isStart);
                    continue;
                }
                $isStart = false;

                if ($first & 0x80) {
                    $fields->add($this->entry($cursor->integer(7)));
                } elseif ($first & 0x40) {
                    $field = $this->literal($cursor, 6);
                    $this->dynamicTable->insert($field);
                    $fields->add($field);
                } else {
                    // Sans indexation, ou à ne jamais indexer : même forme.
                    $fields->add($this->literal($cursor, 4));
                }
            }
        } catch (TruncatedDataException) {
            throw new ParseException('Bloc HPACK tronqué.');
        }

        return $fields->fields();
    }

    private function literal(ByteCursor $cursor, int $prefixBits): Header
    {
        $index = $cursor->integer($prefixBits);
        $name = $index === 0 ? $cursor->string(7) : $this->entry($index)->name;

        return new Header($name, $cursor->string(7));
    }

    private function entry(int $index): Header
    {
        if ($index > self::STATIC_COUNT) {
            return $this->dynamicTable->get($this->dynamicTable->insertedCount() - ($index - self::STATIC_COUNT));
        }

        $entry = HpackStaticTable::ENTRIES[$index] ?? throw new ParseException('Index HPACK nul.');

        return new Header($entry[0], $entry[1]);
    }

    private function resize(int $size, bool $isStart): void
    {
        if (!$isStart || $size > $this->maxTableSize) {
            throw new ParseException('Changement de taille de table HPACK interdit.');
        }
        $this->dynamicTable->resize($size);
    }
}
