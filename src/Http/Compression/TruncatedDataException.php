<?php

declare(strict_types=1);

namespace UniversalMime\Http\Compression;

/**
 * Il manque des octets. Normal au milieu d'un flux, erreur dans un bloc complet : c'est
 * à l'appelant de trancher.
 *
 * @internal
 */
final class TruncatedDataException extends \RuntimeException
{
}
