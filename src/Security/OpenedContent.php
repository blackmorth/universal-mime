<?php

declare(strict_types=1);

namespace UniversalMime\Security;

use UniversalMime\Model\Part;

/**
 * Decrypted content, or content whose signature is valid.
 */
final class OpenedContent
{
    /**
     * @param string[] $signers PEM certificates (S/MIME) or key fingerprints (PGP); empty if
     *                          the content is not signed. Compare with the expected sender:
     *                          a valid signature says who signed, not that it is the right person.
     */
    public function __construct(
        public readonly Part $content,
        public readonly array $signers = [],
    ) {
    }
}
