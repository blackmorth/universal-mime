<?php

declare(strict_types=1);

namespace UniversalMime\Attributes;

use Attribute;

/**
 * Declares the protocols a class applies to.
 * Example: #[Protocol(['HTTP', 'SIP'])]
 */
#[Attribute(Attribute::TARGET_CLASS)]
final class Protocol
{
    /**
     * @param string[] $protocols
     */
    public function __construct(
        public array $protocols,
    ) {
    }
}
