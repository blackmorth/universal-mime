<?php

declare(strict_types=1);

namespace UniversalMime\Encoding\Transfer;

use UniversalMime\Attributes\TransferEncoding;
use UniversalMime\Parser\Stream\MemoryStream;
use UniversalMime\Parser\Stream\StreamInterface;
use UniversalMime\Parser\Stream\StreamReader;

/**
 * uuencode : antérieur à MIME et jamais normalisé comme encodage, mais présent dans
 * d'anciens emails.
 */
#[TransferEncoding('x-uuencode')]
#[TransferEncoding('x-uue')]
#[TransferEncoding('uuencode')]
final class UuStreamDecoder implements TransferDecoderInterface
{
    public function decode(StreamInterface $encoded): StreamInterface
    {
        $lines = preg_split('/\r?\n/', StreamReader::readAll($encoded)) ?: [];
        $decoded = '';
        $started = false;

        foreach ($lines as $line) {
            if (!$started) {
                $started = preg_match('/^begin [0-7]{3,4} /', $line) === 1;
                continue;
            }
            if ($line === 'end' || $line === '') {
                break;
            }
            $decoded .= $this->decodeLine($line);
        }

        return new MemoryStream($decoded);
    }

    private function decodeLine(string $line): string
    {
        // Chaque caractère code 6 bits ; le premier donne la longueur décodée.
        $sixBits = static fn (string $c): int => (\ord($c) - 32) & 0x3F;
        $length = $sixBits($line[0]);
        $values = array_map($sixBits, str_split(substr($line, 1)));

        $bytes = '';
        foreach (array_chunk($values, 4) as $group) {
            // Des relais suppriment les espaces finaux, qui valent zéro.
            [$a, $b, $c, $d] = array_pad($group, 4, 0);
            $bytes .= pack('C3', ($a << 2 | $b >> 4) & 0xFF, ($b << 4 | $c >> 2) & 0xFF, ($c << 6 | $d) & 0xFF);
        }

        return substr(str_pad($bytes, $length, "\0"), 0, $length);
    }
}
