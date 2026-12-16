<?php

declare(strict_types=1);

namespace UniversalMime\Encoding\Transfer;

/**
 * Inverse of a TransferDecoderInterface. Works on a string: writing needs
 * the whole body to compute Content-Length and check the boundary.
 */
interface TransferEncoderInterface
{
    public function encode(string $contents): string;
}
