<?php

declare(strict_types=1);

namespace UniversalMime\Parser\Stream;

final class StreamReader
{
    private const BLOCK_SIZE = 65536;

    /**
     * Lit le flux depuis sa position courante jusqu'à la fin.
     */
    public static function readAll(StreamInterface $stream): string
    {
        if ($stream instanceof MemoryStream) {
            return $stream->readRemaining();
        }

        // Blocs joints à la fin : allonger une chaîne de centaines de Mo bloc par bloc la
        // recopie à chaque agrandissement.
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
