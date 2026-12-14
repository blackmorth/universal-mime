<?php

declare(strict_types=1);

namespace UniversalMime\Encoding\Transfer;

/**
 * Opération inverse d'un TransferDecoderInterface. Travaille sur une chaîne : l'écriture
 * a besoin du corps complet pour calculer Content-Length et vérifier la boundary.
 */
interface TransferEncoderInterface
{
    public function encode(string $contents): string;
}
