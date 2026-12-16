<?php

declare(strict_types=1);

namespace UniversalMime\Tools\Fuzz;

/**
 * Runs a target for a while. Each finding is saved as the input (.bin) and what happened (.txt),
 * under a name made from the input, so that a finding met twice is saved once.
 */
final class Fuzzer
{
    public function __construct(
        private readonly FuzzTarget $target,
        private readonly string $findingsDirectory,
        private readonly float $slowSeconds = 2.0,
    ) {}

    public function run(float $seconds): FuzzReport
    {
        $report = new FuzzReport();
        $end = microtime(true) + $seconds;

        while (microtime(true) < $end) {
            $input = $this->target->nextInput();
            $start = microtime(true);
            try {
                $report->count($this->target->exercise($input));
            } catch (UnstableRewrite $unstable) {
                $this->save($report, Finding::Unstable, $input, $unstable->getMessage());
            } catch (\Throwable $bug) {
                $this->save($report, Finding::Crash, $input, $bug::class . ': ' . $bug->getMessage() . "\n" . $bug->getTraceAsString());
            }
            $elapsed = microtime(true) - $start;
            if ($elapsed > $this->slowSeconds) {
                $this->save($report, Finding::Slow, $input, \sprintf('%.1f s', $elapsed));
            }
        }

        return $report;
    }

    private function save(FuzzReport $report, Finding $finding, string $input, string $what): void
    {
        $report->found($finding);
        $name = $this->findingsDirectory . '/' . $finding->value . '-' . substr(sha1($input), 0, 12);
        if (!is_file($name . '.bin')) {
            file_put_contents($name . '.bin', $input);
            file_put_contents($name . '.txt', $what);
        }
    }
}
