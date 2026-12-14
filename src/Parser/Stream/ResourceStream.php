<?php

declare(strict_types=1);

namespace UniversalMime\Parser\Stream;

final class ResourceStream implements StreamInterface
{
    private string $pushback = '';

    /**
     * @param resource $handle
     */
    public function __construct(
        private $handle
    ) {
    }

    public function readLine(): ?string
    {
        $newline = strpos($this->pushback, "\n");
        if ($newline !== false) {
            $line = substr($this->pushback, 0, $newline + 1);
            $this->pushback = substr($this->pushback, $newline + 1);

            return $line;
        }

        $start = $this->pushback;
        $this->pushback = '';

        $line = $start . $this->checked(feof($this->handle) ? false : fgets($this->handle));

        return $line === '' ? null : $line;
    }

    public function read(int $length): ?string
    {
        if ($length < 1) {
            return '';
        }

        $start = substr($this->pushback, 0, $length);
        $this->pushback = substr($this->pushback, \strlen($start));
        $missing = $length - \strlen($start);

        // Compléter depuis une socket pourrait bloquer alors qu'on a déjà de quoi répondre.
        if ($missing < 1 || ($start !== '' && !stream_get_meta_data($this->handle)['seekable'])) {
            return $start;
        }

        $data = $start . $this->checked(feof($this->handle) ? false : fread($this->handle, $missing));

        return $data === '' && feof($this->handle) ? null : $data;
    }

    public function rewind(): void
    {
        rewind($this->handle);
        $this->pushback = '';
    }

    public function eof(): bool
    {
        return $this->pushback === '' && feof($this->handle);
    }

    /**
     * Permet d’écrire dans le flux (pratique pour les tests).
     */
    public function write(string $data): void
    {
        fwrite($this->handle, $data);
    }

    public function unshift(string $data): void
    {
        $this->pushback = $data . $this->pushback;
    }

    public function close(): void
    {
        fclose($this->handle);
    }

    /**
     * Un délai dépassé ressemble à une fin de données : sans ce contrôle, le message
     * serait tronqué en silence ou la lecture tournerait en boucle.
     */
    private function checked(string|false $data): string
    {
        if (($data === false || $data === '') && stream_get_meta_data($this->handle)['timed_out']) {
            throw new \RuntimeException('Délai de lecture du flux dépassé.');
        }

        return $data === false ? '' : $data;
    }
}
