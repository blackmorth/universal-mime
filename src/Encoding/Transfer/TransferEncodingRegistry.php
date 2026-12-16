<?php

declare(strict_types=1);

namespace UniversalMime\Encoding\Transfer;

use UniversalMime\Attributes\TransferEncoding;

final class TransferEncodingRegistry implements TransferDecoderProvider
{
    /** @var array<string, TransferDecoderInterface> */
    private array $decoders = [];

    /**
     * @param class-string<TransferDecoderInterface>[] $classList classes to scan
     */
    public function __construct(array $classList)
    {
        foreach ($classList as $class) {
            $this->registerClass($class);
        }
    }

    /**
     * @param class-string<TransferDecoderInterface> $class
     */
    private function registerClass(string $class): void
    {
        $this->register(new $class());
    }

    /** Under every encoding named by the decoder's #[TransferEncoding] attributes. */
    private function register(TransferDecoderInterface $decoder): void
    {
        foreach ((new \ReflectionClass($decoder))->getAttributes(TransferEncoding::class) as $attribute) {
            $this->decoders[strtolower($attribute->newInstance()->encoding)] = $decoder;
        }
    }

    /**
     * The same registry, with this decoder in place of the one for its encodings: a decoder
     * configured otherwise, such as `new GzipStreamDecoder(maxInflatedSize: 10_000_000)`.
     */
    public function withDecoder(TransferDecoderInterface $decoder): self
    {
        $registry = clone $this;
        $registry->register($decoder);

        return $registry;
    }

    /**
     * Every encoding the library can decode, plus the application's own.
     *
     * @param class-string<TransferDecoderInterface> ...$additionalDecoders
     */
    public static function withDefaults(string ...$additionalDecoders): self
    {
        return new self([
            Base64StreamDecoder::class,
            QPStreamDecoder::class,
            IdentityStreamDecoder::class,
            GzipStreamDecoder::class,
            DeflateStreamDecoder::class,
            UuStreamDecoder::class,
            ...array_values($additionalDecoders),
        ]);
    }

    public function has(string $encoding): bool
    {
        return isset($this->decoders[strtolower($encoding)]);
    }

    public function get(string $encoding): TransferDecoderInterface
    {
        $encoding = strtolower(trim($encoding));

        // RFC 2045 token forms can appear with comments/parameters in the wild.
        // Keep only the first token before ';' to stay robust.
        $encoding = trim(strtok($encoding, ';') ?: $encoding);

        if (isset($this->decoders[$encoding])) {
            return $this->decoders[$encoding];
        }

        // Fallback RFC 2045: 7bit is identity
        if (isset($this->decoders['7bit'])) {
            return $this->decoders['7bit'];
        }

        throw new \RuntimeException("No Transfer-Encoding decoder found for: $encoding");
    }
}
