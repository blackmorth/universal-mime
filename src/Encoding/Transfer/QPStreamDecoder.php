<?php

declare(strict_types=1);

namespace UniversalMime\Encoding\Transfer;

use UniversalMime\Attributes\RFC;
use UniversalMime\Attributes\TransferEncoding;
use UniversalMime\Parser\Stream\MemoryStream;
use UniversalMime\Parser\Stream\StreamInterface;
use UniversalMime\Parser\Stream\StreamReader;

#[RFC([
    ['2045', 'MIME Quoted-Printable Encoding (section 6.7)']
])]
#[TransferEncoding('quoted-printable')]
final class QPStreamDecoder implements TransferDecoderInterface
{
    public function decode(StreamInterface $encoded): StreamInterface
    {
        $segments = preg_split('/(\r\n|\n|\r)/', StreamReader::readAll($encoded), -1, PREG_SPLIT_DELIM_CAPTURE);
        if ($segments === false) {
            return new MemoryStream('');
        }

        $output = '';
        $count = count($segments);

        for ($i = 0; $i < $count; $i += 2) {
            // RFC 2045 §6.7: transport-padding at end of encoded lines MUST be deleted.
            $line = rtrim($segments[$i], " \t");
            $lineBreak = $segments[$i + 1] ?? '';

            if (str_ends_with($line, '=')) {
                // Soft line break
                $line = substr($line, 0, -1);
                $lineBreak = '';
            }

            $output .= preg_replace_callback(
                '/=([A-Fa-f0-9]{2})/',
                static fn (array $m): string => pack('H2', $m[1]),
                $line
            ) . $lineBreak;
        }

        return new MemoryStream($output);
    }
}
