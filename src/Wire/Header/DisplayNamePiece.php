<?php

declare(strict_types=1);

namespace UniversalMime\Wire\Header;

/**
 * An atom run or a quoted-string of a display name, as found in an address list.
 *
 * @internal
 */
final readonly class DisplayNamePiece
{
    public function __construct(
        public string $gap,   // the blanks or separators before it, written as they were
        public string $token, // the piece as written
        public string $text,  // the piece as read: without quotes nor quoted-pairs
    ) {}
}
