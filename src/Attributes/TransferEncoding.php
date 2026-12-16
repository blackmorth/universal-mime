<?php

declare(strict_types=1);

namespace UniversalMime\Attributes;

use Attribute;

/**
 * Declares that this class implements a MIME Transfer-Encoding (RFC 2045).
 *
 * Example:
 * #[TransferEncoding('base64')]
 * #[TransferEncoding('quoted-printable')]
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::IS_REPEATABLE)]
final class TransferEncoding
{
    public function __construct(
        public readonly string $encoding
    ) {
    }
}
