<?php

declare(strict_types=1);

namespace UniversalMime\Tools\Fuzz;

enum Outcome
{
    /** Read, and rewritten when the target writes. */
    case Accepted;
    /** Refused with the exception the library documents for bad input. */
    case Rejected;
}
