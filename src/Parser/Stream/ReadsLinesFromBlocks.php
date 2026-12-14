<?php

declare(strict_types=1);

namespace UniversalMime\Parser\Stream;

/**
 * readLine() construit sur read() et unshift(), pour les flux bornés.
 *
 * Déléguer à readLine() du flux sous-jacent chercherait un "\n" au-delà de la borne :
 * sur une socket keep-alive, cela bloque en attendant le message suivant.
 */
trait ReadsLinesFromBlocks
{
    abstract public function read(int $length): ?string;

    abstract public function eof(): bool;

    abstract public function unshift(string $data): void;

    public function readLine(): ?string
    {
        $line = '';

        while (!$this->eof()) {
            $block = $this->read(8192);
            if ($block === null) {
                break;
            }

            $newline = strpos($block, "\n");
            if ($newline !== false) {
                $rest = substr($block, $newline + 1);
                if ($rest !== '') {
                    $this->unshift($rest);
                }

                return $line . substr($block, 0, $newline + 1);
            }

            $line .= $block;
        }

        return $line === '' ? null : $line;
    }
}
