<?php

declare(strict_types=1);

namespace UniversalMime\Parser\Stream;

final class StreamReader
{
    private const BLOCK_SIZE = 8192;

    /**
     * Lit le flux depuis sa position courante jusqu'à la fin.
     */
    public static function readAll(StreamInterface $stream): string
    {
        $contents = '';

        while (!$stream->eof()) {
            $block = $stream->read(self::BLOCK_SIZE);
            if ($block === null) {
                break;
            }
            $contents .= $block;
        }

        return $contents;
    }
}
