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
     * gpg fails or omits DECRYPTION_OKAY when the integrity check is missing or wrong:
     * the text already produced must then not be used (EFAIL attack).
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
     * Empty if any single signature is wrong, expired, revoked or from an unknown key.
     *
     * @return string[] key fingerprints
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
     * --armor output with email line endings: gpg writes the system's.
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
     * OpenPGP number of the hash algorithm (RFC 9580 §9.5), or null if nothing was signed.
     */
    public function signatureHashAlgorithm(): ?int
    {
        // SIG_CREATED <type> <key algorithm> <hash algorithm> …
        $isSigned = $this->exitCode === 0
            && preg_match('/^\[GNUPG:\] SIG_CREATED \S+ \d+ (\d+) /m', $this->status, $match);

        return $isSigned ? (int) $match[1] : null;
    }

    private function has(string $keywords): bool
    {
        return preg_match("/^\\[GNUPG:\\] (?:{$keywords})(?: |\$)/m", $this->status) === 1;
    }
}
