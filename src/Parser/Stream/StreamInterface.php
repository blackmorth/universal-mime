<?php

declare(strict_types=1);

namespace UniversalMime\Parser\Stream;

/**
 * Les flux sont supposés bloquants. Une lecture peut rendre moins d'octets que demandé.
 */
interface StreamInterface
{
    /**
     * Au plus $length octets, null en fin de flux.
     */
    public function read(int $length): ?string;

    /**
     * La prochaine ligne avec sa fin de ligne, null en fin de flux.
     */
    public function readLine(): ?string;

    public function eof(): bool;

    /**
     * Revient au début du flux sous-jacent. Pour le corps d'un message lu directement
     * depuis sa source, c'est le début du message et non celui du corps : utiliser
     * Body::contents() pour relire un corps.
     */
    public function rewind(): void;

    public function close(): void;

    public function write(string $data): void;

    /**
     * Remet des octets en tête : ils seront les prochains lus.
     */
    public function unshift(string $data): void;
}
