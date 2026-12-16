<?php

declare(strict_types=1);

namespace UniversalMime\Security;

/**
 * File readable only by the current user, deleted with the object. OpenSSL in PHP
 * only accepts file paths.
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
            throw new \RuntimeException('Cannot write the temporary file.');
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
