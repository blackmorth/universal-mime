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
        $body = new MemoryStream();
        $pendingLineBreak = '';

        while (($line = $stream->readLine()) !== null) {
            if ($isDelimiter($line)) {
                $stream->unshift($line);

                return $body;
            }

            $content = preg_replace('/\r?\n\z/', '', $line) ?? $line;
            $body->write($pendingLineBreak . $content);
            $pendingLineBreak = substr($line, strlen($content));
        }

        $body->write($pendingLineBreak);

        return $body;
    }
}
