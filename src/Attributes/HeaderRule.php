<?php

declare(strict_types=1);

namespace UniversalMime\Attributes;

use Attribute;

/**
 * Defines a rule for a header according to an RFC.
 * Examples:
 *   #[HeaderRule('Content-Type', required: true)]
 *   #[HeaderRule('Date')]
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_PROPERTY)]
final class HeaderRule
{
    public function __construct(
        public string $name,
        public bool $required = false,
    ) {
    }
}
