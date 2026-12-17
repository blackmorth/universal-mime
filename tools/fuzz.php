<?php

/**
 * Mutation fuzzing of the readers. Exits with 1 when it finds a crash, an unstable rewrite or a
 * slow input, saved in the findings directory; replay one with the same target and seed.
 *
 * Usage: php tools/fuzz.php <mime|address|cpim|dkim|h2|hpack|h3> <seed> <seconds> <findings directory>
 */

declare(strict_types=1);

use UniversalMime\Tools\Fuzz\Corpus;
use UniversalMime\Tools\Fuzz\Fuzzer;
use UniversalMime\Tools\Fuzz\Target;

require __DIR__ . '/../vendor/autoload.php';

$arguments = $_SERVER['argv'] ?? null;
if (!is_array($arguments) || count($arguments) !== 5) {
    fwrite(STDERR, "Usage: php tools/fuzz.php <mime|address|cpim|dkim|h2|hpack|h3> <seed> <seconds> <findings directory>\n");
    exit(2);
}
[, $name, $seed, $seconds, $findings] = array_map(static fn(mixed $argument): string => is_string($argument) ? $argument : '', $arguments);

// A notice or a warning is a bug too.
set_error_handler(static function (int $level, string $message, string $file, int $line): bool {
    if ((error_reporting() & $level) === 0) {
        return false;
    }
    throw new ErrorException($message, 0, $level, $file, $line);
});

$corpus = new Corpus(__DIR__ . '/../tests/fixtures');
$target = match ($name) {
    'mime' => new Target\MimeTarget($corpus),
    'address' => new Target\AddressTarget(),
    'cpim' => new Target\CpimTarget($corpus),
    'dkim' => new Target\DkimTarget($corpus),
    'h2' => new Target\Http2Target($corpus),
    'hpack' => new Target\HpackTarget($corpus),
    'h3' => new Target\Http3Target($corpus),
    default => throw new InvalidArgumentException("Unknown target: {$name}"),
};

if (!is_dir($findings) && !mkdir($findings, 0o777, true)) {
    throw new RuntimeException("Cannot create {$findings}");
}
mt_srand((int) $seed);
$report = (new Fuzzer($target, $findings))->run((float) $seconds);

echo json_encode(['target' => $name, 'seed' => (int) $seed] + $report->summary()), "\n";
exit($report->hasFindings() ? 1 : 0);
