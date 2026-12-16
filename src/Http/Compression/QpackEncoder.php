<?php

declare(strict_types=1);

namespace UniversalMime\Http\Compression;

use UniversalMime\Attributes\RFC;
use UniversalMime\Model\Header;

/**
 * Compresses with the static table and Huffman only, for the same reasons as
 * HpackEncoder; no message therefore ever waits for the encoder stream.
 */
#[RFC([
    ['9204', 'QPACK: Field Line Representations (section 4.5)'],
])]
final class QpackEncoder
{
    /** No dynamic entry required, zero base. */
    private const PREFIX = "\0\0";

    /**
     * @param Header[] $fields
     */
    public function encode(array $fields): string
    {
        $block = self::PREFIX;
        foreach ($fields as $field) {
            [$exact, $sameName] = StaticLookup::find(QpackStaticTable::ENTRIES, $field);
            $isSensitive = StaticLookup::isSensitive($field);

            if ($exact !== null) {
                $block .= PrimitiveEncoder::integer($exact, 6, 0xC0);
            } elseif ($sameName !== null) {
                $block .= PrimitiveEncoder::integer($sameName, 4, $isSensitive ? 0x70 : 0x50)
                    . PrimitiveEncoder::string($field->value, 7);
            } else {
                $block .= PrimitiveEncoder::string($field->name, 3, $isSensitive ? 0x30 : 0x20)
                    . PrimitiveEncoder::string($field->value, 7);
            }
        }

        return $block;
    }
}
