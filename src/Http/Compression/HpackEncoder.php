<?php

declare(strict_types=1);

namespace UniversalMime\Http\Compression;

use UniversalMime\Attributes\RFC;
use UniversalMime\Model\Header;

/**
 * Compresses with the static table and Huffman only. Without a dynamic table, the encoder
 * is stateless, and an attacker cannot guess a secret from the size (CRIME).
 */
#[RFC([
    ['7541', 'HPACK: Binary Format (section 6)'],
])]
final class HpackEncoder
{
    private const WITHOUT_INDEXING = 0x00;
    private const NEVER_INDEXED = 0x10;

    /**
     * @param Header[] $fields
     */
    public function encode(array $fields): string
    {
        $block = '';
        foreach ($fields as $field) {
            [$exact, $sameName] = StaticLookup::find(HpackStaticTable::ENTRIES, $field);

            if ($exact !== null) {
                $block .= PrimitiveEncoder::integer($exact, 7, 0x80);
                continue;
            }

            $kind = StaticLookup::isSensitive($field) ? self::NEVER_INDEXED : self::WITHOUT_INDEXING;
            $block .= PrimitiveEncoder::integer($sameName ?? 0, 4, $kind);
            if ($sameName === null) {
                $block .= PrimitiveEncoder::string($field->name, 7);
            }
            $block .= PrimitiveEncoder::string($field->value, 7);
        }

        return $block;
    }
}
