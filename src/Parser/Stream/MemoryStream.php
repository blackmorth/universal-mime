<?php

declare(strict_types=1);

namespace UniversalMime\Parser\Stream;

final class MemoryStream implements StreamInterface
{
    private string $buffer = '';
    private int $position = 0;
    private bool $closed = false;

    // An empty buffer gives one empty read before the end: see read().
    private bool $emptyConsumed = false;

    public function __construct(string $initial = '')
    {
        $this->buffer = $initial;
        $this->position = 0;
    }

    public function read(int $length): ?string
    {
        if ($this->closed) {
            return null;
        }

        // Important case: empty buffer
        if ($this->buffer === '') {

            // First read → returns ""
            if (!$this->emptyConsumed) {
                $this->emptyConsumed = true;
                return '';
            }

            // Second read → now a real EOF
            return null;
        }

        // Non-empty buffer → normal behaviour
        if ($this->eof()) {
            return null;
        }

        $data = substr($this->buffer, $this->position, $length);
        $this->position += \strlen($data);

        return $data;
    }

    public function readLine(): ?string
    {
        if ($this->closed || $this->eof()) {
            return null;
        }

        if ($this->buffer === '') {
            // Otherwise eof() would stay false and a caller waiting for it would loop.
            $this->emptyConsumed = true;

            return null;
        }

        $pos = strpos($this->buffer, "\n", $this->position);

        if ($pos === false) {
            $remaining = substr($this->buffer, $this->position);
            $this->position = \strlen($this->buffer);
            return $remaining === '' ? null : $remaining;
        }

        $line = substr($this->buffer, $this->position, $pos - $this->position + 1);
        $this->position = $pos + 1;

        return $line;
    }

    /** The rest of the stream at once: read from the start, the buffer is returned without a copy. */
    public function readRemaining(): string
    {
        if ($this->closed) {
            return '';
        }
        $this->emptyConsumed = true;
        $remaining = $this->position === 0 ? $this->buffer : substr($this->buffer, $this->position);
        $this->position = \strlen($this->buffer);

        return $remaining;
    }

    public function eof(): bool
    {
        // Empty buffer: EOF only after the first read
        if ($this->buffer === '') {
            return $this->emptyConsumed;
        }

        return $this->position >= \strlen($this->buffer);
    }

    public function write(string $data): void
    {
        if ($this->closed) {
            throw new \RuntimeException("Stream is closed; cannot write.");
        }
        $this->buffer .= $data;
    }

    public function rewind(): void
    {
        $this->position = 0;
        $this->emptyConsumed = false;
    }

    public function close(): void
    {
        $this->closed = true;
        $this->buffer = '';
        $this->position = 0;
        $this->emptyConsumed = true;
    }

    public function getContents(): string
    {
        return $this->buffer;
    }

    public function unshift(string $data): void
    {
        $length = \strlen($data);

        if ($length <= $this->position && substr($this->buffer, $this->position - $length, $length) === $data) {
            $this->position -= $length;

            return;
        }

        // Data different from what was just read: it is inserted.
        $this->buffer = substr($this->buffer, 0, $this->position) . $data . substr($this->buffer, $this->position);
    }
}
