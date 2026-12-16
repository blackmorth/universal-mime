<?php

declare(strict_types=1);

namespace UniversalMime\Model;

use UniversalMime\Attributes\RFC;

#[RFC([
    ['2046', 'Multipart Media Type: Common Syntax (section 5.1.1)'],
])]
final class BoundaryGenerator
{
    /**
     * Token characters only: some SIP stacks misread a quoted boundary.
     */
    public static function generate(): string
    {
        return 'um-' . bin2hex(random_bytes(16));
    }
}
