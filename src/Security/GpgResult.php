<?php

declare(strict_types=1);

namespace UniversalMime\Security;

/**
 * @internal
 */
final class GpgResult
{
    public function __construct(
        private readonly int $exitCode,
        public readonly string $output,
        private readonly string $status,
    ) {
    }

    /**
     * gpg échoue ou omet DECRYPTION_OKAY quand le contrôle d'intégrité manque ou est faux :
     * le texte déjà produit ne doit alors pas être utilisé (attaque EFAIL).
     */
    public function isDecrypted(): bool
    {
        return $this->exitCode === 0 && $this->has('DECRYPTION_OKAY');
    }

    public function isSigned(): bool
    {
        return $this->has('NEWSIG|GOODSIG|BADSIG|ERRSIG|EXPSIG|EXPKEYSIG|REVKEYSIG|VALIDSIG');
    }

    /**
     * Vide si une seule des signatures est fausse, expirée, révoquée ou d'une clé inconnue.
     *
     * @return string[] empreintes des clés
     */
    public function validSigners(): array
    {
        if ($this->exitCode !== 0 || !$this->has('GOODSIG') || $this->has('BADSIG|ERRSIG|EXPSIG|EXPKEYSIG|REVKEYSIG')) {
            return [];
        }

        preg_match_all('/^\[GNUPG:\] VALIDSIG ([0-9A-F]+)/m', $this->status, $match);

        return array_values(array_unique($match[1]));
    }

    private function has(string $keywords): bool
    {
        return preg_match("/^\\[GNUPG:\\] (?:{$keywords})(?: |\$)/m", $this->status) === 1;
    }
}
