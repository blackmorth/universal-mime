<?php

declare(strict_types=1);

namespace UniversalMime\Tools\Fuzz;

enum Finding: string
{
    case Crash = 'crash';
    case Unstable = 'unstable';
    case Slow = 'slow';
}
