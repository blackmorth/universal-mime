<?php

declare(strict_types=1);

namespace UniversalMime\Parser\Stream;

/**
 * Lit un corps terminé par une ligne spéciale (boundary MIME, end-line MSRP).
 */
final class DelimitedBody
{
    /**
     * Le délimiteur reste à lire dans le flux. Le saut de ligne qui le précède lui
     * appartient (RFC 2046 §5.1.1, RFC 4975 §7.1) ; sans délimiteur, il fait partie du corps.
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
