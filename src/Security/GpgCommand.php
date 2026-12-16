<?php

declare(strict_types=1);

namespace UniversalMime\Security;

use UniversalMime\Exception\SecurityException;

/**
 * Runs the gpg program. Decisions are made on its status lines, meant for
 * programs, and never on its messages.
 */
final class GpgCommand
{
    /**
     * @param string $homeDirectory keyring to use. Any key it holds can validate
     *                              a signature: put only verified keys in it.
     */
    public function __construct(
        private readonly string $homeDirectory,
        private readonly string $binary = 'gpg',
    ) {
    }

    /**
     * @param string[] $arguments
     */
    public function run(
        array $arguments,
        string $input,
        #[\SensitiveParameter]
        string $passphrase = '',
    ): GpgResult {
        // Files rather than pipes: gpg and PHP cannot wait for each other.
        $files = [0 => $this->file($input), 1 => $this->file(), 2 => $this->file(), 3 => $this->file()];

        $process = @proc_open(
            [
                $this->binary, '--homedir', $this->homeDirectory, '--batch', '--no-tty', '--status-fd', '3',
                '--pinentry-mode', 'loopback', '--passphrase-fd', '4', ...array_values($arguments),
            ],
            $files + [4 => ['pipe', 'r']],
            $pipes
        );
        if ($process === false) {
            throw new SecurityException("Impossible de lancer {$this->binary}.");
        }

        fwrite($pipes[4], $passphrase . "\n");
        fclose($pipes[4]);
        $exitCode = proc_close($process);

        return new GpgResult($exitCode, $this->read($files[1]), $this->read($files[3]));
    }

    /**
     * @return resource
     */
    private function file(string $contents = '')
    {
        $file = tmpfile();
        if ($file === false || fwrite($file, $contents) !== \strlen($contents)) {
            throw new \RuntimeException('Cannot write the temporary file.');
        }
        rewind($file);

        return $file;
    }

    /**
     * @param resource $file
     */
    private function read($file): string
    {
        // gpg moved the shared descriptor forward, but PHP still thinks it is at the start and
        // would ignore a plain rewind.
        fseek($file, 0, SEEK_END);
        rewind($file);

        return (string) stream_get_contents($file);
    }
}
