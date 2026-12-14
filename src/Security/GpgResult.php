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

    /**
     * Sortie de --armor avec des fins de ligne d'email : gpg écrit celles du système.
     */
    public function armoredOutput(): string
    {
        return preg_replace('/\r?\n/', "\r\n", $this->output) ?? $this->output;
    }

    public function isEncrypted(): bool
    {
        return $this->exitCode === 0 && $this->has('END_ENCRYPTION');
    }

    /**
     * Numéro OpenPGP de l'algorithme de hachage (RFC 9580 §9.5), ou null si rien n'a été signé.
     */
    public function signatureHashAlgorithm(): ?int
    {
        // SIG_CREATED <type> <algorithme de clé> <algorithme de hachage> …
        $isSigned = $this->exitCode === 0
            && preg_match('/^\[GNUPG:\] SIG_CREATED \S+ \d+ (\d+) /m', $this->status, $match);

        return $isSigned ? (int) $match[1] : null;
    }

    private function has(string $keywords): bool
    {
        return preg_match("/^\\[GNUPG:\\] (?:{$keywords})(?: |\$)/m", $this->status) === 1;
    }
}
