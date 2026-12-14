<?php

declare(strict_types=1);

namespace UniversalMime\Exception;

/**
 * Le message reçu viole son propre cadrage (longueur, chunks) : le lire quand même
 * donnerait un corps tronqué ou décalé sans que l'appelant le sache.
 */
final class ParseException extends \RuntimeException
{
}
