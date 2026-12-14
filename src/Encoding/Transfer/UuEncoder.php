<?php

declare(strict_types=1);

namespace UniversalMime\Encoding\Transfer;

use UniversalMime\Attributes\TransferEncoding;

#[TransferEncoding('x-uuencode')]
#[TransferEncoding('x-uue')]
#[TransferEncoding('uuencode')]
final class UuEncoder implements TransferEncoderInterface
{
    public function encode(string $contents): string
    {
        $lines = $contents === '' ? "`\n" : convert_uuencode($contents);

        return "begin 644 data\r\n" . str_replace("\n", "\r\n", $lines) . 'end';
    }
}
