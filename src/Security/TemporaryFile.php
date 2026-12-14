<?php

declare(strict_types=1);

namespace UniversalMime\Security;

/**
 * Fichier lisible par le seul utilisateur courant, effacé avec l'objet. OpenSSL en PHP
 * n'accepte que des chemins de fichiers.
 *
 * @internal
 */
final class TemporaryFile
{
    public readonly string $path;

    public function __construct(string $contents = '')
    {
        $path = tempnam(sys_get_temp_dir(), 'um-');
        if ($path === false || file_put_contents($path, $contents) !== \strlen($contents)) {
            throw new \RuntimeException('Fichier temporaire impossible à écrire.');
        }
        $this->path = $path;
    }

    public function __destruct()
    {
        @unlink($this->path);
    }

    public function contents(): string
    {
        return (string) file_get_contents($this->path);
    }
}
