<?php

declare(strict_types=1);

namespace UniversalMime\Encoding;

use UniversalMime\Attributes\RFC;
use UniversalMime\Encoding\Transfer\IdentityStreamDecoder;
use UniversalMime\Encoding\Transfer\TransferDecoderProvider;
use UniversalMime\Encoding\Transfer\TransferEncoderRegistry;
use UniversalMime\Model\HeaderBag;
use UniversalMime\Parser\Stream\StreamInterface;

/**
 * Les encodages empilés sur un corps, du plus externe au plus interne.
 *
 * Un encodage inconnu arrête la pile : ce qu'il enveloppe est illisible, donc le corps
 * reste encodé à partir de là, à la lecture comme à l'écriture. Un message lu puis
 * réécrit garde ainsi un corps conforme à ses headers.
 */
#[RFC([
    ['2045', 'Content-Transfer-Encoding Header Field (section 6)'],
    ['9110', 'Content-Encoding (section 8.4)'],
    ['9112', 'Transfer-Encoding (section 6.1)'],
])]
final class EncodingLayers
{
    private const IDENTITY = ['7bit', '8bit', 'binary', 'identity'];

    /**
     * @param string[] $encodings du plus externe au plus interne, en minuscules
     */
    private function __construct(private readonly array $encodings)
    {
    }

    /**
     * Content-Encoding s'applique au contenu, Content-Transfer-Encoding par-dessus.
     */
    public static function ofContent(HeaderBag $headers): self
    {
        return new self([
            ...array_reverse(self::tokens($headers, 'Content-Transfer-Encoding')),
            ...array_reverse(self::tokens($headers, 'Content-Encoding')),
        ]);
    }

    /**
     * Transfer-Encoding du message. "chunked", toujours le plus externe, en est exclu :
     * c'est un cadrage, voir isChunked().
     */
    public static function ofTransfer(HeaderBag $headers): self
    {
        $encodings = array_reverse(self::tokens($headers, 'Transfer-Encoding'));
        if (($encodings[0] ?? null) === 'chunked') {
            array_shift($encodings);
        }

        return new self($encodings);
    }

    public static function isChunked(HeaderBag $headers): bool
    {
        $encodings = self::tokens($headers, 'Transfer-Encoding');

        return end($encodings) === 'chunked';
    }

    public function decode(StreamInterface $stream, TransferDecoderProvider $decoders): StreamInterface
    {
        foreach ($this->encodings as $encoding) {
            $decoder = $decoders->get($encoding);

            // Le registre rend le décodeur identité pour un encodage qu'il ne connaît pas.
            $isUnknown = $decoder === null
                || ($decoder instanceof IdentityStreamDecoder && !\in_array($encoding, self::IDENTITY, true));
            if ($isUnknown) {
                break;
            }

            $stream = $decoder->decode($stream);
        }

        return $stream;
    }

    public function encode(string $contents, TransferEncoderRegistry $encoders): string
    {
        $known = [];
        foreach ($this->encodings as $encoding) {
            $encoder = $encoders->get($encoding);
            if ($encoder === null) {
                break;
            }
            $known[] = $encoder;
        }

        foreach (array_reverse($known) as $encoder) {
            $contents = $encoder->encode($contents);
        }

        return $contents;
    }

    /**
     * @return string[]
     */
    private static function tokens(HeaderBag $headers, string $name): array
    {
        $tokens = [];
        foreach ($headers->all($name) as $header) {
            // Paramètres et commentaires se rencontrent sur ces champs, sans effet sur le décodage.
            $value = preg_replace('/\([^()]*\)/', '', $header->value) ?? $header->value;
            foreach (explode(',', $value) as $token) {
                $token = strtolower(trim(explode(';', $token, 2)[0]));
                if ($token !== '') {
                    $tokens[] = $token;
                }
            }
        }

        return $tokens;
    }
}
