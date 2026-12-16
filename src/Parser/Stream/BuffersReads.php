<?php

declare(strict_types=1);

namespace UniversalMime\Parser\Stream;

/**
 * Line reading and pushback on top of a bounded source.
 *
 * Delegating readLine() to the underlying stream would look for a "\n" beyond the bound: on
 * a keep-alive socket, that blocks waiting for the next message. The block read is
 * walked by offset, since copying it on each line cost more than the parsing.
 */
trait BuffersReads
{
    private string $buffer = '';
    private int $offset = 0;

    /**
     * Reads the source without going past the bound. Null when exhausted.
     */
    abstract private function readSource(int $length): ?string;

    abstract private function isSourceExhausted(): bool;

    public function read(int $length): ?string
    {
        if ($this->offset < \strlen($this->buffer)) {
            $data = substr($this->buffer, $this->offset, $length);
            $this->offset += \strlen($data);

            return $data;
        }

        return $this->isSourceExhausted() ? null : $this->readSource($length);
    }

    public function readLine(): ?string
    {
        $line = '';

        while (true) {
            $newline = strpos($this->buffer, "\n", $this->offset);
            if ($newline !== false) {
                $line .= substr($this->buffer, $this->offset, $newline + 1 - $this->offset);
                $this->offset = $newline + 1;

                return $line;
            }

            $line .= substr($this->buffer, $this->offset);
            $this->clearBuffer();

            $block = $this->isSourceExhausted() ? null : $this->readSource(8192);
            if ($block === null) {
                return $line === '' ? null : $line;
            }
            $this->buffer = $block;
        }
    }

    public function eof(): bool
    {
        return $this->offset >= \strlen($this->buffer) && $this->isSourceExhausted();
    }

    public function unshift(string $data): void
    {
        $this->buffer = $data . substr($this->buffer, $this->offset);
        $this->offset = 0;
    }

    private function clearBuffer(): void
    {
        $this->buffer = '';
        $this->offset = 0;
    }
}
