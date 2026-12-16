<?php

declare(strict_types=1);

namespace UniversalMime\Exception;

/**
 * The message to write holds a value that cannot be serialised safely
 * (line break in a header, invalid field name…).
 */
final class WriteException extends \RuntimeException
{
}
