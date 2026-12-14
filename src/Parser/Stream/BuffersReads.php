<?php

declare(strict_types=1);

namespace UniversalMime\Parser\Stream;

/**
 * Lecture par lignes et pushback au-dessus d'une source bornée.
 *
 * Déléguer readLine() au flux sous-jacent chercherait un "\n" au-delà de la borne : sur
 * une socket keep-alive, cela bloque en attendant le message suivant. Le bloc lu est
 * parcouru par décalage, car le recopier à chaque ligne coûtait plus que l'analyse.
 */
trait BuffersReads
{
    private string $buffer = '';
    private int $offset = 0;

    /**
     * Lit la source sans dépasser la borne. Null quand elle est épuisée.
     */
    abstract private function readSource(int $length): ?string;

    abstract private function isSourceExhausted(): bool;

    public function read(int $length): ?string
    {
        if ($this->offset < \strlen($this->buffer)) {
            $data = substr($this->buffer, $this->offset, $length);
            $this->offset += \strlen($data);

            return $data;
        }

        return $this->isSourceExhausted() ? null : $this->readSource($length);
    }

    public function readLine(): ?string
    {
        $line = '';

        while (true) {
            $newline = strpos($this->buffer, "\n", $this->offset);
            if ($newline !== false) {
                $line .= substr($this->buffer, $this->offset, $newline + 1 - $this->offset);
                $this->offset = $newline + 1;

                return $line;
            }

            $line .= substr($this->buffer, $this->offset);
            $this->clearBuffer();

            $block = $this->isSourceExhausted() ? null : $this->readSource(8192);
            if ($block === null) {
                return $line === '' ? null : $line;
            }
            $this->buffer = $block;
        }
    }

    public function eof(): bool
    {
        return $this->offset >= \strlen($this->buffer) && $this->isSourceExhausted();
    }

    public function unshift(string $data): void
    {
        $this->buffer = $data . substr($this->buffer, $this->offset);
        $this->offset = 0;
    }

    private function clearBuffer(): void
    {
        $this->buffer = '';
        $this->offset = 0;
    }
}
