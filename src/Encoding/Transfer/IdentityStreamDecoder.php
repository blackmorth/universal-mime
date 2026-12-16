<?php

declare(strict_types=1);

namespace UniversalMime\Encoding\Transfer;

use UniversalMime\Attributes\RFC;
use UniversalMime\Attributes\TransferEncoding;
use UniversalMime\Parser\Stream\StreamInterface;

/**
 * Identity decoder for 7bit / 8bit / binary (RFC 2045 §2.8).
 * Applies no transformation, returns the input stream as is.
 */
#[RFC([
    ['2045', 'MIME: 7bit / 8bit / binary identity encodings (section 2.8)'],
])]
#[TransferEncoding('7bit')]
#[TransferEncoding('8bit')]
#[TransferEncoding('binary')]
#[TransferEncoding('identity')]
final class IdentityStreamDecoder implements TransferDecoderInterface
{
    public function decode(StreamInterface $encoded): StreamInterface
    {
        // Identity: no change, the stream is returned as is.
        return $encoded;
    }
}
