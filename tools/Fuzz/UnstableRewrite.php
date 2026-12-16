<?php

declare(strict_types=1);

namespace UniversalMime\Tools\Fuzz;

/**
 * write(parse(write(x))) differs from write(x): rewriting a message must be enough once.
 */
final class UnstableRewrite extends \RuntimeException
{
    public function __construct(string $first, string $second)
    {
        parent::__construct("write(parse(write(x))) !== write(x)\n--- first\n" . substr($first, 0, 3000) . "\n--- second\n" . substr($second, 0, 3000));
    }
}
