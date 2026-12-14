<?php

declare(strict_types=1);

namespace UniversalMime\Exception;

/**
 * Le message à écrire contient une valeur qui ne peut pas être sérialisée sans danger
 * (retour à la ligne dans un header, nom de champ invalide…).
 */
final class WriteException extends \RuntimeException
{
}
