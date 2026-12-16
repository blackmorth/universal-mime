<?php

declare(strict_types=1);

namespace UniversalMime\Exception;

/**
 * Invalid signature, decryption failure, unprotected content, or a body that decompresses
 * beyond its ceiling. The content is never returned in that case.
 */
final class SecurityException extends \RuntimeException {}
