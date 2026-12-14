<?php

declare(strict_types=1);

namespace UniversalMime\Security;

use UniversalMime\Exception\SecurityException;

/**
 * @internal
 */
final class OpensslFailure
{
    /**
     * Ajoute à la raison la dernière erreur d'OpenSSL, et vide sa file.
     */
    public static function because(string $reason): SecurityException
    {
        $details = [];
        while (($error = openssl_error_string()) !== false) {
            $details[] = $error;
        }

        return new SecurityException($details === [] ? "{$reason}." : "{$reason} : " . end($details));
    }
}
