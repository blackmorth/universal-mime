<?php

declare(strict_types=1);

namespace UniversalMime\Writer;

use UniversalMime\Model\HeaderBag;

/**
 * Assembled body and the headers describing it: writing a multipart may change
 * the announced boundary, so both must travel together.
 */
final class WrittenEntity
{
    public function __construct(
        public readonly HeaderBag $headers,
        public readonly string $body,
    ) {
    }
}
