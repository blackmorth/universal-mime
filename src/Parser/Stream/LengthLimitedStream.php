<?php

declare(strict_types=1);

namespace UniversalMime\Parser\Stream;

/**
 * Les $limit prochains octets d'un flux. Le flux sous-jacent peut être en avance sur ce
 * qui a été lu ici, mais ne dépasse jamais la borne.
 */
final class LengthLimitedStream implements StreamInterface
{
    use BuffersReads;

    private int $consumed = 0;

    public function __construct(
        private readonly StreamInterface $stream,
        private readonly int $limit
    ) {
    }

    public function close(): void
    {
        $this->stream->close();
    }

    public function rewind(): void
    {
        $this->stream->rewind();
        $this->consumed = 0;
        $this->clearBuffer();
    }

    public function write(string $data): void
    {
        $this->stream->write($data);
    }

    private function readSource(int $length): ?string
    {
        $data = $this->stream->read(min($length, $this->limit - $this->consumed));
        $this->consumed += \strlen($data ?? '');

        return $data;
    }

    private function isSourceExhausted(): bool
    {
        return $this->consumed >= $this->limit || $this->stream->eof();
    }
}
