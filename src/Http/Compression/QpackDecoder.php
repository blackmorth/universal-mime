<?php

declare(strict_types=1);

namespace UniversalMime\Http\Compression;

use UniversalMime\Attributes\RFC;
use UniversalMime\Exception\ParseException;
use UniversalMime\Model\Header;

/**
 * Décompresse les headers HTTP/3. Une instance par sens de connexion.
 *
 * La table dynamique arrive sur un flux à part (feedEncoderStream), dans un ordre
 * quelconque par rapport aux messages : un bloc peut donc devoir attendre (isBlocked).
 */
#[RFC([
    ['9204', 'QPACK: Field Compression for HTTP/3'],
])]
final class QpackDecoder
{
    private readonly DynamicTable $dynamicTable;
    private string $pendingInstructions = '';
    private string $acknowledgements = '';
    private int $acknowledgedInserts = 0;

    /**
     * @param int $maxTableCapacity le SETTINGS_QPACK_MAX_TABLE_CAPACITY annoncé à l'autre côté
     */
    public function __construct(
        private readonly int $maxTableCapacity = 0,
        private readonly int $maxHeaderListSize = 262144,
    ) {
        // L'émetteur choisit la taille réelle avant d'insérer quoi que ce soit.
        $this->dynamicTable = new DynamicTable(0);
    }

    /**
     * Octets reçus sur le flux d'encodeur QPACK, sans son type de flux (0x02).
     */
    public function feedEncoderStream(string $bytes): void
    {
        $cursor = new ByteCursor($this->pendingInstructions . $bytes);
        $complete = 0;

        try {
            while (!$cursor->isAtEnd()) {
                $this->applyInstruction($cursor);
                $complete = $cursor->position;
            }
        } catch (TruncatedDataException) {
            // L'instruction sera relue en entier avec les octets suivants.
        }

        $this->pendingInstructions = substr($this->pendingInstructions . $bytes, $complete);

        // Aucune instruction valable ne dépasse la table : sinon, la mémoire grandirait sans fin.
        if (\strlen($this->pendingInstructions) > $this->maxTableCapacity + 64) {
            throw new ParseException('Instruction QPACK trop longue.');
        }
    }

    /**
     * Vrai s'il manque des instructions du flux d'encodeur pour lire ce bloc.
     */
    public function isBlocked(string $block): bool
    {
        try {
            return $this->requiredInsertCount((new ByteCursor($block))->integer(8)) > $this->dynamicTable->insertedCount();
        } catch (TruncatedDataException) {
            throw new ParseException('Bloc QPACK tronqué.');
        }
    }

    /**
     * @return list<Header>
     */
    public function decode(int $streamId, string $block): array
    {
        if ($this->isBlocked($block)) {
            throw new ParseException('Bloc QPACK lu avant les entrées de table dont il dépend.');
        }

        $cursor = new ByteCursor($block);
        $fields = new FieldList($this->maxHeaderListSize);

        try {
            $required = $this->requiredInsertCount($cursor->integer(8));
            $isNegative = ($cursor->peek() & 0x80) !== 0;
            $delta = $cursor->integer(7);
            $base = $isNegative ? $required - $delta - 1 : $required + $delta;
            if ($base < 0) {
                throw new ParseException('Base QPACK négative.');
            }

            while (!$cursor->isAtEnd()) {
                $fields->add($this->field($cursor, $base, $required));
            }
        } catch (TruncatedDataException) {
            throw new ParseException('Bloc QPACK tronqué.');
        }

        if ($required > 0) {
            $this->acknowledgements .= PrimitiveEncoder::integer($streamId, 7, 0x80);
            $this->acknowledgedInserts = max($this->acknowledgedInserts, $required);
        }

        return $fields->fields();
    }

    /**
     * Octets à envoyer sur le flux de décodeur QPACK. Sans eux, l'autre côté finit par ne
     * plus pouvoir utiliser sa table.
     */
    public function takeDecoderStream(): string
    {
        $bytes = $this->acknowledgements;
        $this->acknowledgements = '';

        $newInserts = $this->dynamicTable->insertedCount() - $this->acknowledgedInserts;
        if ($newInserts > 0) {
            $bytes .= PrimitiveEncoder::integer($newInserts, 6);
            $this->acknowledgedInserts += $newInserts;
        }

        return $bytes;
    }

    /**
     * À appeler quand un flux est abandonné sans que ses headers aient été lus.
     */
    public function cancelStream(int $streamId): void
    {
        if ($this->maxTableCapacity > 0) {
            $this->acknowledgements .= PrimitiveEncoder::integer($streamId, 6, 0x40);
        }
    }

    private function applyInstruction(ByteCursor $cursor): void
    {
        $first = $cursor->peek();

        if ($first & 0x80) {
            $index = $cursor->integer(6);
            $name = $first & 0x40 ? $this->staticEntry($index)->name : $this->recentEntry($index)->name;
            $this->insert(new Header($name, $cursor->string(7)));
        } elseif ($first & 0x40) {
            $name = $cursor->string(5);
            $this->insert(new Header($name, $cursor->string(7)));
        } elseif ($first & 0x20) {
            $capacity = $cursor->integer(5);
            if ($capacity > $this->maxTableCapacity) {
                throw new ParseException('Table QPACK plus grande que la limite annoncée.');
            }
            $this->dynamicTable->resize($capacity);
        } else {
            $this->insert($this->recentEntry($cursor->integer(5)));
        }
    }

    private function field(ByteCursor $cursor, int $base, int $required): Header
    {
        $first = $cursor->peek();

        if ($first & 0x80) {
            $index = $cursor->integer(6);

            return $first & 0x40 ? $this->staticEntry($index) : $this->dynamicEntry($base - 1 - $index, $required);
        }
        if ($first & 0x40) {
            $index = $cursor->integer(4);
            $entry = $first & 0x10 ? $this->staticEntry($index) : $this->dynamicEntry($base - 1 - $index, $required);

            return new Header($entry->name, $cursor->string(7));
        }
        if ($first & 0x20) {
            $name = $cursor->string(3);

            return new Header($name, $cursor->string(7));
        }
        if ($first & 0x10) {
            return $this->dynamicEntry($base + $cursor->integer(4), $required);
        }

        $entry = $this->dynamicEntry($base + $cursor->integer(3), $required);

        return new Header($entry->name, $cursor->string(7));
    }

    private function insert(Header $field): void
    {
        if (DynamicTable::sizeOf($field) > $this->dynamicTable->capacity()) {
            throw new ParseException('Entrée QPACK plus grande que la table.');
        }
        $this->dynamicTable->insert($field);
    }

    private function staticEntry(int $index): Header
    {
        $entry = QpackStaticTable::ENTRIES[$index] ?? throw new ParseException('Index QPACK statique inconnu.');

        return new Header($entry[0], $entry[1]);
    }

    private function recentEntry(int $relativeIndex): Header
    {
        return $this->dynamicTable->get($this->dynamicTable->insertedCount() - 1 - $relativeIndex);
    }

    /**
     * Une référence au-delà du nombre annoncé marcherait parfois, selon l'ordre d'arrivée.
     */
    private function dynamicEntry(int $absoluteIndex, int $required): Header
    {
        if ($absoluteIndex >= $required) {
            throw new ParseException('Référence QPACK au-delà des entrées annoncées.');
        }

        return $this->dynamicTable->get($absoluteIndex);
    }

    /**
     * Le nombre est transmis modulo deux fois la table ; la RFC donne ce calcul (§4.5.1.1).
     */
    private function requiredInsertCount(int $encoded): int
    {
        if ($encoded === 0) {
            return 0;
        }

        $maxEntries = intdiv($this->maxTableCapacity, 32);
        $fullRange = 2 * $maxEntries;
        if ($encoded > $fullRange) {
            throw new ParseException('Nombre d\'entrées QPACK invalide.');
        }

        $maxValue = $this->dynamicTable->insertedCount() + $maxEntries;
        $required = intdiv($maxValue, $fullRange) * $fullRange + $encoded - 1;

        if ($required > $maxValue) {
            if ($required <= $fullRange) {
                throw new ParseException('Nombre d\'entrées QPACK invalide.');
            }
            $required -= $fullRange;
        }

        return $required === 0 ? throw new ParseException('Nombre d\'entrées QPACK invalide.') : $required;
    }
}
