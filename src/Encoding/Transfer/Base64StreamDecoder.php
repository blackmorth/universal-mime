<?php

declare(strict_types=1);

namespace UniversalMime\Encoding\Transfer;

use UniversalMime\Attributes\RFC;
use UniversalMime\Attributes\TransferEncoding;
use UniversalMime\Parser\Stream\MemoryStream;
use UniversalMime\Parser\Stream\StreamInterface;
use UniversalMime\Parser\Stream\StreamReader;

/**
 * Decodes a Base64 stream (RFC 2045 §6.8).
 * Works for email attachments, SIP/CPIM, 3GPP, etc.
 */
#[RFC([
    ['2045', 'MIME Base64 Content-Transfer-Encoding (section 6.8)'],
])]
#[TransferEncoding('base64')]
final class Base64StreamDecoder implements TransferDecoderInterface
{
    public function decode(StreamInterface $encoded): StreamInterface
    {
        // RFC 2045 §6.8: characters outside Base64 alphabet are ignored.
        $clean = preg_replace('/[^A-Za-z0-9+\/=]/', '', StreamReader::readAll($encoded)) ?? '';

        // Some generators concatenate several base64 blocks: "=" ends a block,
        // not necessarily the data.
        $decoded = '';
        foreach (explode('=', $clean) as $block) {
            // A lone character only encodes 6 bits: it is lost, but not the rest.
            if (\strlen($block) % 4 === 1) {
                $block = substr($block, 0, -1);
            }
            $decoded .= base64_decode($block);
        }

        return new MemoryStream($decoded);
    }
}
