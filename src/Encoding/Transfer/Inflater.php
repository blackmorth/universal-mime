<?php

declare(strict_types=1);

namespace UniversalMime\Encoding\Transfer;

use UniversalMime\Exception\SecurityException;

/**
 * Decompresses with a ceiling: a few kilobytes of gzip can inflate a thousandfold ("zip bomb").
 * The input is fed in small chunks, so the memory used stays close to the ceiling.
 */
final class Inflater
{
    /** Default ceiling on a decompressed body, in octets. */
    public const DEFAULT_LIMIT = 64 * 1024 * 1024;

    private const CHUNK = 8192;

    /**
     * @param list<int> $encodings ZLIB_ENCODING_* formats, tried in order
     * @return ?string null when no format reads the data to its end
     *
     * @throws SecurityException when the decompressed data exceeds $limit octets
     */
    public static function inflate(string $compressed, array $encodings, int $limit): ?string
    {
        foreach ($encodings as $encoding) {
            $inflated = self::inflateAs($compressed, $encoding, $limit);
            if ($inflated !== null) {
                return $inflated;
            }
        }

        return null;
    }

    private static function inflateAs(string $compressed, int $encoding, int $limit): ?string
    {
        $context = inflate_init($encoding);
        if ($context === false) {
            return null;
        }

        $inflated = '';
        foreach (str_split($compressed, self::CHUNK) as $chunk) {
            $part = @inflate_add($context, $chunk, ZLIB_SYNC_FLUSH);
            if ($part === false) {
                return null;
            }
            $inflated .= $part;
            if (\strlen($inflated) > $limit) {
                throw new SecurityException("Decompressed body exceeds {$limit} octets.");
            }
            // What follows the end of the compressed stream is ignored, as gzdecode() does.
            if (inflate_get_status($context) === ZLIB_STREAM_END) {
                return $inflated;
            }
        }

        // Truncated data: rejected, as gzdecode() does.
        return null;
    }
}
