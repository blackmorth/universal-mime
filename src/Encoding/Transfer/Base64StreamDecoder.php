<?php

declare(strict_types=1);

namespace UniversalMime\Encoding\Transfer;

use UniversalMime\Attributes\RFC;
use UniversalMime\Attributes\TransferEncoding;
use UniversalMime\Parser\Stream\MemoryStream;
use UniversalMime\Parser\Stream\StreamInterface;
use UniversalMime\Parser\Stream\StreamReader;

/**
 * Décode un flux Base64 (RFC 2045 §6.8).
 * Compatible avec les attachments email, SIP/CPIM, 3GPP, etc.
 */
#[RFC([
    ['2045', 'MIME Base64 Content-Transfer-Encoding (section 6.8)']
])]
#[TransferEncoding('base64')]
final class Base64StreamDecoder implements TransferDecoderInterface
{
    public function decode(StreamInterface $encoded): StreamInterface
    {
        // RFC 2045 §6.8: characters outside Base64 alphabet are ignored.
        $clean = preg_replace('/[^A-Za-z0-9+\/=]/', '', StreamReader::readAll($encoded)) ?? '';

        // Certains générateurs concatènent plusieurs blocs base64 : "=" termine un bloc,
        // pas forcément les données.
        $decoded = '';
        foreach (explode('=', $clean) as $block) {
            // Un caractère isolé ne code que 6 bits : il est perdu, mais pas le reste.
            if (\strlen($block) % 4 === 1) {
                $block = substr($block, 0, -1);
            }
            $decoded .= base64_decode($block);
        }

        return new MemoryStream($decoded);
    }
}
