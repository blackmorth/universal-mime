<?php

declare(strict_types=1);

namespace UniversalMime\Parser\Stream;

final class StreamReader
{
    private const BLOCK_SIZE = 65536;

    /**
     * Reads the stream from its current position to the end.
     */
    public static function readAll(StreamInterface $stream): string
    {
        if ($stream instanceof MemoryStream) {
            return $stream->readRemaining();
        }

        // Blocks joined at the end: growing a string of hundreds of MB block by block
        // copies it on every growth.
        $blocks = [];
        while (!$stream->eof()) {
            $block = $stream->read(self::BLOCK_SIZE);
            if ($block === null) {
                break;
            }
            $blocks[] = $block;
        }

        return implode('', $blocks);
    }
}
