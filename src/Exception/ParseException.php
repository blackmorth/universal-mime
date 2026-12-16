<?php

declare(strict_types=1);

namespace UniversalMime\Exception;

/**
 * The received message breaks its own framing (length, chunks): reading it anyway
 * would give a truncated or shifted body without the caller knowing.
 */
final class ParseException extends \RuntimeException
{
}
