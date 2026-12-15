<?php

declare(strict_types=1);

namespace UniversalMime\Model;

use UniversalMime\Attributes\RFC;

#[RFC([
    ['2045', 'MIME Part One: Format of Internet Message Bodies'],
    ['2046', 'MIME Part Two: Media Types'],
    ['6838', 'Media Type Specifications and Registration Procedures'],
    ['6839', 'Structured Syntax Suffixes'],
])]
final class ContentType
{
    /**
     * @param Parameter[] $parameters
     */
    public function __construct(
        public readonly string $type,          // "application"
        public readonly string $subtype,       // "json"
        public readonly ?string $suffix = null, // "xml" si "application/soap+xml"
        public readonly array $parameters = [] // param. MIME normaux ou étendus
    ) {
    }

    public function mime(): string
    {
        if ($this->suffix !== null) {
            return "{$this->type}/{$this->subtype}+{$this->suffix}";
        }
        return "{$this->type}/{$this->subtype}";
    }

    public function hasParam(string $name): bool
    {
        $n = strtolower($name);
        foreach ($this->parameters as $p) {
            if ($p->lowerName() === $n) {
                return true;
            }
        }
        return false;
    }

    public function getParam(string $name): ?Parameter
    {
        $n = strtolower($name);
        foreach ($this->parameters as $p) {
            if ($p->lowerName() === $n) {
                return $p;
            }
        }
        return null;
    }

    public static function fromHeaderValue(string $value): self
    {
        [$typePart, $paramStrings] = HeaderValueTokenizer::splitMainAndParameters($value);
        $typePart = strtolower(trim($typePart));

        $type = $typePart;
        $subtype = '';
        $suffix = null;

        if (str_contains($typePart, '/')) {
            [$type, $subtypePart] = explode('/', $typePart, 2);
            $type = trim($type);
            $subtypePart = trim($subtypePart);

            $plus = strrpos($subtypePart, '+');
            if ($plus !== false) {
                // RFC 6838 §4.2.8 : le suffixe suit le dernier "+"
                $subtype = substr($subtypePart, 0, $plus);
                $suffix = substr($subtypePart, $plus + 1);
            } else {
                $subtype = $subtypePart;
            }
        }

        $parameters = Parameter::parseParameters($paramStrings);

        return new self($type, $subtype, $suffix, $parameters);
    }

    public function isMultipart(): bool
    {
        return strtolower($this->type) === 'multipart';
    }

    /**
     * La boundary d'un multipart, null si elle manque ou est vide.
     */
    public function boundary(): ?string
    {
        $boundary = $this->getParam('boundary')?->value;

        return $boundary === '' ? null : $boundary;
    }

    public function withParam(string $name, string $value): self
    {
        $others = array_filter(
            $this->parameters,
            static fn (Parameter $p): bool => $p->lowerName() !== strtolower($name)
        );

        return new self($this->type, $this->subtype, $this->suffix, [...$others, new Parameter($name, $value)]);
    }

    /**
     * @param bool $continuations voir Parameter::toHeaderString()
     */
    public function toHeaderValue(bool $continuations = false): string
    {
        return Parameter::appendTo($this->mime(), $this->parameters, $continuations);
    }
}
