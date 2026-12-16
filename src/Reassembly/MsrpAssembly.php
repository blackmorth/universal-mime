<?php

declare(strict_types=1);

namespace UniversalMime\Reassembly;

use UniversalMime\Exception\ParseException;
use UniversalMime\Model\Message;

/**
 * An MSRP message being received.
 *
 * @internal
 */
final class MsrpAssembly
{
    /** @var resource writes at a given position without copying what was already received */
    private $buffer;

    private int $bufferLength = 0;

    /** Number of octets received without a gap from the start. */
    private int $contiguousLength = 0;

    private ?int $totalLength = null;

    /** @var \SplMinHeap<array{int, int}> pieces received after a gap: [start, end] */
    private \SplMinHeap $afterGap;

    public function __construct(
        public readonly Message $firstChunk,
        private readonly int $maxLength,
    ) {
        $buffer = fopen('php://memory', 'w+');
        if ($buffer === false) {
            throw new \RuntimeException('Buffer memory unavailable.');
        }
        $this->buffer = $buffer;
        $this->afterGap = new \SplMinHeap();
    }

    /**
     * When pieces overlap, the last one received wins (RFC 4975 §7.1).
     */
    public function write(int $start, string $bytes, bool $isLast): void
    {
        $from = $start - 1;
        $to = $from + \strlen($bytes);
        if ($to > $this->maxLength) {
            throw new ParseException("MSRP message larger than {$this->maxLength} octets.");
        }

        if ($from > $this->bufferLength) {
            fseek($this->buffer, 0, SEEK_END);
            fwrite($this->buffer, str_repeat("\0", $from - $this->bufferLength));
        }
        fseek($this->buffer, $from);
        fwrite($this->buffer, $bytes);
        $this->bufferLength = max($this->bufferLength, $to);

        if ($isLast) {
            $this->totalLength = $to;
        }

        $this->afterGap->insert([$from, $to]);
        while (!$this->afterGap->isEmpty() && $this->afterGap->top()[0] <= $this->contiguousLength) {
            $this->contiguousLength = max($this->contiguousLength, $this->afterGap->extract()[1]);
        }
    }

    public function isComplete(): bool
    {
        return $this->totalLength !== null && $this->contiguousLength >= $this->totalLength;
    }

    public function contents(): string
    {
        return (string) stream_get_contents($this->buffer, $this->totalLength, 0);
    }
}
