<?php

declare(strict_types=1);

namespace UniversalMime\Parser\Stream;

/**
 * Reads a body ended by a special line (MIME boundary, MSRP end-line).
 */
final class DelimitedBody
{
    /**
     * The delimiter is left to read in the stream. The line break before it
     * belongs to it (RFC 2046 §5.1.1, RFC 4975 §7.1); without a delimiter, it is part of the body.
     *
     * @param \Closure(string): bool $isDelimiter
     */
    public static function read(StreamInterface $stream, \Closure $isDelimiter): MemoryStream
    {
        $body = '';
        $pendingLineBreak = '';

        while (($line = $stream->readLine()) !== null) {
            if ($isDelimiter($line)) {
                $stream->unshift($line);

                return new MemoryStream($body);
            }

            $body .= $pendingLineBreak;
            if (str_ends_with($line, "\r\n")) {
                $pendingLineBreak = "\r\n";
                $body .= substr($line, 0, -2);
            } elseif (str_ends_with($line, "\n")) {
                $pendingLineBreak = "\n";
                $body .= substr($line, 0, -1);
            } else {
                $pendingLineBreak = '';
                $body .= $line;
            }
        }

        return new MemoryStream($body . $pendingLineBreak);
    }
}
