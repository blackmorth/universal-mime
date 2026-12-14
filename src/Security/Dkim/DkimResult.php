<?php

declare(strict_types=1);

namespace UniversalMime\Security\Dkim;

/**
 * Résultat d'une des signatures DKIM d'un email.
 */
final class DkimResult
{
    /**
     * @param string $domain domaine qui a signé. N'importe qui peut signer pour son propre domaine :
     *                       à comparer à celui du From avant d'accorder sa confiance.
     * @param string[] $signedHeaders noms, en minuscules, des headers couverts ; les autres ont pu être modifiés
     * @param bool $isTest le domaine se dit en phase d'essai : un échec ne doit pas pénaliser l'email
     */
    public function __construct(
        public readonly DkimStatus $status,
        public readonly string $domain,
        public readonly string $selector,
        public readonly string $reason = '',
        public readonly array $signedHeaders = [],
        public readonly bool $isTest = false,
    ) {
    }

    public function isValid(): bool
    {
        return $this->status === DkimStatus::Pass;
    }
}
