<?php

declare(strict_types=1);

namespace UniversalMime\Security;

use UniversalMime\Exception\SecurityException;

/**
 * Appelle le programme gpg. Les décisions se prennent sur ses lignes d'état, prévues pour
 * les programmes, et jamais sur ses messages.
 */
final class GpgCommand
{
    /**
     * @param string $homeDirectory trousseau à utiliser. Toute clé qu'il contient peut valider
     *                              une signature : n'y mettre que des clés vérifiées.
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
        // Des fichiers plutôt que des tubes : gpg et PHP ne peuvent pas s'attendre l'un l'autre.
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
            throw new \RuntimeException('Fichier temporaire impossible à écrire.');
        }
        rewind($file);

        return $file;
    }

    /**
     * @param resource $file
     */
    private function read($file): string
    {
        // gpg a fait avancer le descripteur partagé, mais PHP se croit encore au début et
        // ignorerait un simple retour à zéro.
        fseek($file, 0, SEEK_END);
        rewind($file);

        return (string) stream_get_contents($file);
    }
}
