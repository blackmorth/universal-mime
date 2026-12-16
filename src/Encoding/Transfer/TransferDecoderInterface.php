<?php

declare(strict_types=1);

namespace UniversalMime\Encoding\Transfer;

use UniversalMime\Parser\Stream\StreamInterface;

interface TransferDecoderInterface
{
    /**
     * Takes a raw (encoded) stream and returns a decoded stream.
     *
     * The result MUST be a readable StreamInterface.
     */
    public function decode(StreamInterface $encoded): StreamInterface;
}
