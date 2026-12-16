<?php

declare(strict_types=1);

namespace UniversalMime\Tools\Fuzz;

final class FuzzReport
{
    private int $accepted = 0;

    private int $rejected = 0;

    /** @var array<string, int> by Finding value */
    private array $findings = [];

    public function count(Outcome $outcome): void
    {
        $outcome === Outcome::Accepted ? $this->accepted++ : $this->rejected++;
    }

    public function found(Finding $finding): void
    {
        $this->findings[$finding->value] = ($this->findings[$finding->value] ?? 0) + 1;
    }

    public function hasFindings(): bool
    {
        return $this->findings !== [];
    }

    /**
     * @return array<string, int>
     */
    public function summary(): array
    {
        return ['accepted' => $this->accepted, 'rejected' => $this->rejected] + $this->findings;
    }
}
