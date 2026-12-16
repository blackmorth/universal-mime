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
     * Adds OpenSSL's last error to the reason, and empties its queue.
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
