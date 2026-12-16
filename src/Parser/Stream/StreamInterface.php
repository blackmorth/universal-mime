<?php

declare(strict_types=1);

namespace UniversalMime\Parser\Stream;

/**
 * Streams are assumed blocking. A read may return fewer octets than requested.
 */
interface StreamInterface
{
    /**
     * At most $length octets, null at end of stream.
     */
    public function read(int $length): ?string;

    /**
     * The next line with its line ending, null at end of stream.
     */
    public function readLine(): ?string;

    public function eof(): bool;

    /**
     * Goes back to the start of the underlying stream. For the body of a message read directly
     * from its source, that is the start of the message, not of the body: use
     * Body::contents() to reread a body.
     */
    public function rewind(): void;

    public function close(): void;

    public function write(string $data): void;

    /**
     * Puts octets back in front: they will be the next ones read.
     */
    public function unshift(string $data): void;
}
