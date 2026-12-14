<?php

declare(strict_types=1);

namespace UniversalMime\Encoding\Transfer;

use UniversalMime\Attributes\TransferEncoding;

final class TransferEncodingRegistry implements TransferDecoderProvider
{
    /** @var array<string, TransferDecoderInterface> */
    private array $decoders = [];

    /**
     * @param class-string<TransferDecoderInterface>[] $classList Liste des classes à analyser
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
        $ref = new \ReflectionClass($class);

        foreach ($ref->getAttributes(TransferEncoding::class) as $attr) {
            /** @var TransferEncoding $annotation */
            $annotation = $attr->newInstance();

            $encoding = strtolower($annotation->encoding);

            /** @var TransferDecoderInterface $instance */
            $instance = $ref->newInstance();

            $this->decoders[$encoding] = $instance;
        }
    }

    /**
     * Tous les encodages que la bibliothèque sait décoder, plus ceux de l'application.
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
