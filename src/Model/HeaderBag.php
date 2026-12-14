<?php

declare(strict_types=1);

namespace UniversalMime\Model;

use UniversalMime\Attributes\RFC;

/**
 * @implements \IteratorAggregate<int, Header>
 */
#[RFC([
    ['5322', 'Internet Message Format (Multiple Header Fields)'],
])]
final class HeaderBag implements \IteratorAggregate, \Countable
{
    /** @var Header[] */
    private readonly array $headers;

    /** @var array<string, Header[]> lowercase index */
    private readonly array $index;

    private ?ContentType $contentType = null;

    /**
     * @param Header[] $headers
     */
    public function __construct(array $headers)
    {
        $this->headers = $headers;

        $idx = [];
        foreach ($headers as $h) {
            $idx[$h->lowerName()][] = $h;
        }
        $this->index = $idx;
    }

    public function get(string $name): ?Header
    {
        $key = strtolower($name);
        return $this->index[$key][0] ?? null;
    }

    /**
     * @return Header[]
     */
    public function all(string $name): array
    {
        return $this->index[strtolower($name)] ?? [];
    }

    /**
     * @return Header[]
     */
    public function headers(): array
    {
        return $this->headers;
    }

    public function count(): int
    {
        return \count($this->headers);
    }

    /**
     * @return \ArrayIterator<int, Header>
     */
    public function getIterator(): \ArrayIterator
    {
        return new \ArrayIterator(array_values($this->headers));
    }

    public function has(string $name): bool
    {
        return isset($this->index[strtolower($name)]);
    }

    /**
     * Remplace toutes les occurrences du header par une seule, à la place de la première.
     */
    public function with(string $name, string $value): self
    {
        $lowerName = strtolower($name);
        $headers = [];
        $replaced = false;

        foreach ($this->headers as $header) {
            if ($header->lowerName() !== $lowerName) {
                $headers[] = $header;
                continue;
            }
            if (!$replaced) {
                $headers[] = new Header($name, $value);
                $replaced = true;
            }
        }

        if (!$replaced) {
            $headers[] = new Header($name, $value);
        }

        return new self($headers);
    }

    /**
     * Ajoute une occurrence, pour les headers répétables (Received, Via…).
     */
    public function withAdded(string $name, string $value): self
    {
        return new self([...$this->headers, new Header($name, $value)]);
    }

    public function without(string $name): self
    {
        $lowerName = strtolower($name);

        return new self(array_values(array_filter(
            $this->headers,
            static fn (Header $header): bool => $header->lowerName() !== $lowerName
        )));
    }

    public function contentType(): ?ContentType
    {
        $header = $this->get('Content-Type');

        if ($header === null) {
            return null;
        }

        return $this->contentType ??= ContentType::fromHeaderValue($header->value);
    }

    public function contentDisposition(): ?ContentDisposition
    {
        $header = $this->get('Content-Disposition');

        return $header === null ? null : ContentDisposition::fromHeaderValue($header->value);
    }
}
