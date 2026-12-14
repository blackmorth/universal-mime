<?php

declare(strict_types=1);

namespace UniversalMime\Encoding\Transfer;

use UniversalMime\Attributes\TransferEncoding;

#[TransferEncoding('7bit')]
#[TransferEncoding('8bit')]
#[TransferEncoding('binary')]
#[TransferEncoding('identity')]
final class IdentityEncoder implements TransferEncoderInterface
{
    public function encode(string $contents): string
    {
        return $contents;
    }
}
