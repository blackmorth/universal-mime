<?php

declare(strict_types=1);

namespace UniversalMime\Sip;

/**
 * Parameters in their order, looked up by name without regard to case (RFC 3261 §7.3.1).
 *
 * @implements \IteratorAggregate<int, SipParameter>
 */
final class SipParameters implements \IteratorAggregate, \Countable
{
    /**
     * @param list<SipParameter> $parameters
     */
    public function __construct(public readonly array $parameters = []) {}

    /**
     * @param string $separator ";" after a URI or a Via, "," in an authentication value
     */
    public static function fromString(string $parameters, string $separator): self
    {
        return new self(array_map(SipParameter::fromString(...), ValueSplitter::split($parameters, $separator)));
    }

    public function get(string $name): ?SipParameter
    {
        foreach ($this->parameters as $parameter) {
            if (strcasecmp($parameter->name, $name) === 0) {
                return $parameter;
            }
        }

        return null;
    }

    /** The value, or null when the parameter is missing or has none (`;lr`). */
    public function value(string $name): ?string
    {
        return $this->get($name)?->value;
    }

    public function has(string $name): bool
    {
        return $this->get($name) !== null;
    }

    public function toString(string $separator): string
    {
        return implode($separator, array_map(strval(...), $this->parameters));
    }

    /**
     * @return \ArrayIterator<int, SipParameter>
     */
    public function getIterator(): \ArrayIterator
    {
        return new \ArrayIterator($this->parameters);
    }

    public function count(): int
    {
        return \count($this->parameters);
    }
}
