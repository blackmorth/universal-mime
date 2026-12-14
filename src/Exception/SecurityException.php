<?php

declare(strict_types=1);

namespace UniversalMime\Exception;

/**
 * Signature invalide, déchiffrement impossible ou contenu non protégé. Le contenu n'est
 * jamais rendu dans ce cas.
 */
final class SecurityException extends \RuntimeException
{
}
