<?php

declare(strict_types=1);

namespace UniversalMime\Http\Compression;

/**
 * Octets are missing. Normal mid-stream, an error in a complete block: it is
 * up to the caller to decide.
 *
 * @internal
 */
final class TruncatedDataException extends \RuntimeException
{
}
