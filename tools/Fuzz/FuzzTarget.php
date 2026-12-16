<?php

declare(strict_types=1);

namespace UniversalMime\Tools\Fuzz;

/**
 * One reader of the library under fuzz: how to build an input, and what to do with it.
 */
interface FuzzTarget
{
    public function nextInput(): string;

    /**
     * @throws UnstableRewrite when rewriting is not stable
     * @throws \Throwable any other exception is a bug
     */
    public function exercise(string $input): Outcome;
}
