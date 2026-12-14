<?php

declare(strict_types=1);

namespace UniversalMime\Security;

use UniversalMime\Model\Part;

/**
 * Contenu déchiffré, ou dont la signature est valide.
 */
final class OpenedContent
{
    /**
     * @param string[] $signers certificats PEM (S/MIME) ou empreintes de clé (PGP) ; vide si
     *                          le contenu n'est pas signé. À comparer à l'expéditeur attendu :
     *                          une signature valide dit qui a signé, pas que c'est la bonne personne.
     */
    public function __construct(
        public readonly Part $content,
        public readonly array $signers = [],
    ) {
    }
}
