<?php

declare(strict_types=1);

namespace UniversalMime\Exception;

/**
 * Invalid signature, decryption failure or unprotected content. The content is
 * never returned in that case.
 */
final class SecurityException extends \RuntimeException
{
}
