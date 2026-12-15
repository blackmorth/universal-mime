<?php

declare(strict_types=1);

namespace UniversalMime\Parser\Stream;

final class MemoryStream implements StreamInterface
{
    private string $buffer = '';
    private int $position = 0;
    private bool $closed = false;

    // Ajout important
    private bool $emptyConsumed = false;

    public function __construct(string $initial = '')
    {
        $this->buffer = $initial;
        $this->position = 0;
    }

    public function read(int $length): ?string
    {
        if ($this->closed) {
            return null;
        }

        // Cas très IMPORTANT : buffer vide
        if ($this->buffer === '') {

            // Première lecture → retourne "" (comme attend le test)
            if (!$this->emptyConsumed) {
                $this->emptyConsumed = true;
                return '';
            }

            // Deuxième lecture → maintenant EOF réel
            return null;
        }

        // Buffer non vide → comportement normal
        if ($this->eof()) {
            return null;
        }

        $data = substr($this->buffer, $this->position, $length);
        $this->position += \strlen($data);

        return $data;
    }

    public function readLine(): ?string
    {
        if ($this->closed || $this->eof()) {
            return null;
        }

        if ($this->buffer === '') {
            // Sans cela, eof() resterait faux et un appelant qui l'attend bouclerait.
            $this->emptyConsumed = true;

            return null;
        }

        $pos = strpos($this->buffer, "\n", $this->position);

        if ($pos === false) {
            $remaining = substr($this->buffer, $this->position);
            $this->position = \strlen($this->buffer);
            return $remaining === '' ? null : $remaining;
        }

        $line = substr($this->buffer, $this->position, $pos - $this->position + 1);
        $this->position = $pos + 1;

        return $line;
    }

    /** Le reste du flux d'un coup : lu depuis le début, le tampon est rendu sans copie. */
    public function readRemaining(): string
    {
        if ($this->closed) {
            return '';
        }
        $this->emptyConsumed = true;
        $remaining = $this->position === 0 ? $this->buffer : substr($this->buffer, $this->position);
        $this->position = \strlen($this->buffer);

        return $remaining;
    }

    public function eof(): bool
    {
        // Buffer vide : EOF seulement après la première lecture
        if ($this->buffer === '') {
            return $this->emptyConsumed;
        }

        return $this->position >= \strlen($this->buffer);
    }

    public function write(string $data): void
    {
        if ($this->closed) {
            throw new \RuntimeException("Stream is closed; cannot write.");
        }
        $this->buffer .= $data;
    }

    public function rewind(): void
    {
        $this->position = 0;
        $this->emptyConsumed = false;
    }

    public function close(): void
    {
        $this->closed = true;
        $this->buffer = '';
        $this->position = 0;
        $this->emptyConsumed = true;
    }

    public function getContents(): string
    {
        return $this->buffer;
    }

    public function unshift(string $data): void
    {
        $length = \strlen($data);

        if ($length <= $this->position && substr($this->buffer, $this->position - $length, $length) === $data) {
            $this->position -= $length;

            return;
        }

        // Données différentes de celles qui viennent d'être lues : on les insère.
        $this->buffer = substr($this->buffer, 0, $this->position) . $data . substr($this->buffer, $this->position);
    }
}
