<?php

declare(strict_types=1);

namespace UniversalMime\Http\Compression;

use UniversalMime\Attributes\RFC;
use UniversalMime\Exception\ParseException;
use UniversalMime\Model\Header;

/**
 * Decompresses HTTP/3 headers. One instance per connection direction.
 *
 * The dynamic table arrives on a separate stream (feedEncoderStream), in any order
 * relative to the messages: a block may therefore have to wait (isBlocked).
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
     * @param int $maxTableCapacity the SETTINGS_QPACK_MAX_TABLE_CAPACITY announced to the other side
     */
    public function __construct(
        private readonly int $maxTableCapacity = 0,
        private readonly int $maxHeaderListSize = 262144,
    ) {
        // The sender picks the real size before inserting anything.
        $this->dynamicTable = new DynamicTable(0);
    }

    /**
     * Octets received on the QPACK encoder stream, without its stream type (0x02).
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
            // The instruction will be read again whole with the next octets.
        }

        $this->pendingInstructions = substr($this->pendingInstructions . $bytes, $complete);

        // No valid instruction exceeds the table: otherwise memory would grow without end.
        if (\strlen($this->pendingInstructions) > $this->maxTableCapacity + 64) {
            throw new ParseException('Instruction QPACK trop longue.');
        }
    }

    /**
     * True if encoder stream instructions are missing to read this block.
     */
    public function isBlocked(string $block): bool
    {
        try {
            return $this->requiredInsertCount((new ByteCursor($block))->integer(8)) > $this->dynamicTable->insertedCount();
        } catch (TruncatedDataException) {
            throw new ParseException('Truncated QPACK block.');
        }
    }

    /**
     * @return list<Header>
     */
    public function decode(int $streamId, string $block): array
    {
        if ($this->isBlocked($block)) {
            throw new ParseException('QPACK block read before the table entries it depends on.');
        }

        $cursor = new ByteCursor($block);
        $fields = new FieldList($this->maxHeaderListSize);

        try {
            $required = $this->requiredInsertCount($cursor->integer(8));
            $isNegative = ($cursor->peek() & 0x80) !== 0;
            $delta = $cursor->integer(7);
            $base = $isNegative ? $required - $delta - 1 : $required + $delta;
            if ($base < 0) {
                throw new ParseException('Negative QPACK base.');
            }

            while (!$cursor->isAtEnd()) {
                $fields->add($this->field($cursor, $base, $required));
            }
        } catch (TruncatedDataException) {
            throw new ParseException('Truncated QPACK block.');
        }

        if ($required > 0) {
            $this->acknowledgements .= PrimitiveEncoder::integer($streamId, 7, 0x80);
            $this->acknowledgedInserts = max($this->acknowledgedInserts, $required);
        }

        return $fields->fields();
    }

    /**
     * Octets to send on the QPACK decoder stream. Without them, the other side ends up
     * unable to use its table.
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
     * Call when a stream is abandoned without its headers having been read.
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
                throw new ParseException('QPACK table larger than the announced limit.');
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
            throw new ParseException('QPACK entry larger than the table.');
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
     * A reference beyond the announced count would sometimes work, depending on arrival order.
     */
    private function dynamicEntry(int $absoluteIndex, int $required): Header
    {
        if ($absoluteIndex >= $required) {
            throw new ParseException('QPACK reference beyond the announced entries.');
        }

        return $this->dynamicTable->get($absoluteIndex);
    }

    /**
     * The count is sent modulo twice the table; the RFC gives this computation (§4.5.1.1).
     */
    private function requiredInsertCount(int $encoded): int
    {
        if ($encoded === 0) {
            return 0;
        }

        $maxEntries = intdiv($this->maxTableCapacity, 32);
        $fullRange = 2 * $maxEntries;
        if ($encoded > $fullRange) {
            throw new ParseException('Invalid QPACK entry count.');
        }

        $maxValue = $this->dynamicTable->insertedCount() + $maxEntries;
        $required = intdiv($maxValue, $fullRange) * $fullRange + $encoded - 1;

        if ($required > $maxValue) {
            if ($required <= $fullRange) {
                throw new ParseException('Invalid QPACK entry count.');
            }
            $required -= $fullRange;
        }

        return $required === 0 ? throw new ParseException('Invalid QPACK entry count.') : $required;
    }
}
