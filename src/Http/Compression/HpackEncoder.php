<?php

declare(strict_types=1);

namespace UniversalMime\Http\Compression;

use UniversalMime\Attributes\RFC;
use UniversalMime\Model\Header;

/**
 * Compresse avec la table statique et Huffman seulement. Sans table dynamique, l'encodeur
 * n'a pas d'état, et un attaquant ne peut pas deviner un secret d'après la taille (CRIME).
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
