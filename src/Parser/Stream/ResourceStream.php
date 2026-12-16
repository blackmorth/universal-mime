<?php

declare(strict_types=1);

namespace UniversalMime\Parser\Stream;

final class ResourceStream implements StreamInterface
{
    private string $pushback = '';

    private ?bool $seekable = null;

    /**
     * @param resource $handle
     */
    public function __construct(
        private $handle
    ) {
    }

    public function readLine(): ?string
    {
        $newline = strpos($this->pushback, "\n");
        if ($newline !== false) {
            $line = substr($this->pushback, 0, $newline + 1);
            $this->pushback = substr($this->pushback, $newline + 1);

            return $line;
        }

        $start = $this->pushback;
        $this->pushback = '';

        $line = $start . $this->checked(feof($this->handle) ? false : fgets($this->handle));

        return $line === '' ? null : $line;
    }

    public function read(int $length): ?string
    {
        if ($length < 1) {
            return '';
        }

        $start = substr($this->pushback, 0, $length);
        $this->pushback = substr($this->pushback, \strlen($start));
        $missing = $length - \strlen($start);

        // Refilling from a socket could block while there is already enough to answer.
        if ($missing < 1 || ($start !== '' && !stream_get_meta_data($this->handle)['seekable'])) {
            return $start;
        }

        $data = $start . $this->checked(feof($this->handle) ? false : fread($this->handle, $missing));

        return $data === '' && feof($this->handle) ? null : $data;
    }

    public function rewind(): void
    {
        rewind($this->handle);
        $this->pushback = '';
    }

    public function eof(): bool
    {
        if ($this->pushback !== '') {
            return false;
        }
        if (feof($this->handle)) {
            return true;
        }

        // feof() only sees the end after a read that met it: a loop "until eof()" would then
        // parse one empty message more. On a seekable stream (file, memory) a one-octet read
        // cannot block: the octet is kept for the next read. A socket keeps the plain answer.
        $this->seekable ??= stream_get_meta_data($this->handle)['seekable'];
        if (!$this->seekable) {
            return false;
        }
        $this->pushback = $this->checked(fread($this->handle, 1));

        return $this->pushback === '';
    }

    /**
     * Allows writing to the stream (handy for tests).
     */
    public function write(string $data): void
    {
        fwrite($this->handle, $data);
    }

    public function unshift(string $data): void
    {
        $this->pushback = $data . $this->pushback;
    }

    public function close(): void
    {
        fclose($this->handle);
    }

    /**
     * An exceeded timeout looks like the end of data: without this check, the message
     * would be silently truncated or reading would loop.
     */
    private function checked(string|false $data): string
    {
        if (($data === false || $data === '') && stream_get_meta_data($this->handle)['timed_out']) {
            throw new \RuntimeException('Stream read timeout exceeded.');
        }

        return $data === false ? '' : $data;
    }
}
