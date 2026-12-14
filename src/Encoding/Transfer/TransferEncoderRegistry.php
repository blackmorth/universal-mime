<?php

declare(strict_types=1);

namespace UniversalMime\Encoding\Transfer;

use UniversalMime\Attributes\TransferEncoding;

/**
 * Associe un nom d'encodage à son encodeur, d'après l'attribut #[TransferEncoding].
 */
final class TransferEncoderRegistry
{
    /** @var array<string, TransferEncoderInterface> */
    private array $encoders = [];

    public function __construct(TransferEncoderInterface ...$encoders)
    {
        foreach ($encoders as $encoder) {
            foreach ((new \ReflectionClass($encoder))->getAttributes(TransferEncoding::class) as $attribute) {
                $this->encoders[strtolower($attribute->newInstance()->encoding)] = $encoder;
            }
        }
    }

    /**
     * Tous les encodages que la bibliothèque sait produire, plus ceux de l'application.
     */
    public static function withDefaults(TransferEncoderInterface ...$additionalEncoders): self
    {
        return new self(
            new IdentityEncoder(),
            new Base64Encoder(),
            new QPEncoder(),
            new GzipEncoder(),
            new DeflateEncoder(),
            new UuEncoder(),
            ...array_values($additionalEncoders),
        );
    }

    public function get(string $encoding): ?TransferEncoderInterface
    {
        return $this->encoders[strtolower($encoding)] ?? null;
    }
}
