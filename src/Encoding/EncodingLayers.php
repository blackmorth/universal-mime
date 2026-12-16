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
 * The encodings stacked on a body, from outermost to innermost.
 *
 * An unknown encoding stops the stack: what it wraps is unreadable, so the body
 * stays encoded from there on, when reading as when writing. A message read then
 * rewritten thus keeps a body consistent with its headers.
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
     * @param string[] $encodings from outermost to innermost, lowercase
     */
    private function __construct(private readonly array $encodings)
    {
    }

    /**
     * Content-Encoding applies to the content, Content-Transfer-Encoding on top of it.
     */
    public static function ofContent(HeaderBag $headers): self
    {
        return new self([
            ...array_reverse(self::tokens($headers, 'Content-Transfer-Encoding')),
            ...array_reverse(self::tokens($headers, 'Content-Encoding')),
        ]);
    }

    /**
     * The message's Transfer-Encoding. "chunked", always the outermost, is excluded:
     * it is framing, see isChunked().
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

            // The registry returns the identity decoder for an encoding it does not know.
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
            // Parameters and comments appear on these fields, with no effect on decoding.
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
