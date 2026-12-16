<?php

declare(strict_types=1);

namespace UniversalMime\Tools\Fuzz\Target;

use UniversalMime\Security\Dkim\TxtRecordResolver;
use UniversalMime\Security\DkimVerifier;
use UniversalMime\Tools\Fuzz\Corpus;
use UniversalMime\Tools\Fuzz\FuzzTarget;
use UniversalMime\Tools\Fuzz\Mutator;
use UniversalMime\Tools\Fuzz\Outcome;

/** DKIM verification: it must answer with a result for any email, never throw. */
final class DkimTarget implements FuzzTarget
{
    private readonly Mutator $mutator;

    private readonly DkimVerifier $verifier;

    public function __construct(Corpus $corpus)
    {
        $this->mutator = new Mutator($corpus->messages, Mutator::MIME_TOKENS);
        // No network: every key lookup finds nothing.
        $this->verifier = new DkimVerifier(new class implements TxtRecordResolver {
            /** @return list<string> */
            public function txtRecords(string $name): array
            {
                return [];
            }
        });
    }

    public function nextInput(): string
    {
        return $this->mutator->mutate($this->mutator->sample());
    }

    public function exercise(string $input): Outcome
    {
        $this->verifier->verify($input, new \DateTimeImmutable('2026-12-01'));

        return Outcome::Accepted;
    }
}
