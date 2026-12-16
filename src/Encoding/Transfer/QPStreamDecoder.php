<?php

declare(strict_types=1);

namespace UniversalMime\Encoding\Transfer;

use UniversalMime\Attributes\RFC;
use UniversalMime\Attributes\TransferEncoding;
use UniversalMime\Parser\Stream\MemoryStream;
use UniversalMime\Parser\Stream\StreamInterface;
use UniversalMime\Parser\Stream\StreamReader;

#[RFC([
    ['2045', 'MIME Quoted-Printable Encoding (section 6.7)'],
])]
#[TransferEncoding('quoted-printable')]
final class QPStreamDecoder implements TransferDecoderInterface
{
    public function decode(StreamInterface $encoded): StreamInterface
    {
        // RFC 2045 §6.7: transport-padding at end of encoded lines MUST be deleted.
        $encodedText = preg_replace('/(?<![ \t])[ \t]++(?=[\r\n]|\z)/', '', StreamReader::readAll($encoded)) ?? '';

        return new MemoryStream(quoted_printable_decode($encodedText));
    }
}
