<?php

declare(strict_types=1);

namespace UniversalMime\Sip;

/**
 * `name`, `name=token` or `name="quoted string"`: the quoting is kept, since some servers require it
 * (Digest `realm`, `nonce`…) and some values need it (`+sip.instance="<urn:uuid:…>"`).
 */
final class SipParameter
{
    private const TOKEN = '/^[A-Za-z0-9.!%*_+`\'~:\[\]@\/?-]+$/D';

    public function __construct(
        public readonly string $name,
        public readonly ?string $value = null,
        public readonly bool $quoted = false,
    ) {}

    /** Quoted only if the value is not a token. */
    public static function of(string $name, ?string $value = null): self
    {
        return new self($name, $value, $value !== null && preg_match(self::TOKEN, $value) !== 1);
    }

    public static function fromString(string $parameter): self
    {
        $equals = strpos($parameter, '=');
        if ($equals === false) {
            return new self(trim($parameter));
        }
        $name = trim(substr($parameter, 0, $equals));
        $value = trim(substr($parameter, $equals + 1));
        if (\strlen($value) >= 2 && $value[0] === '"' && str_ends_with($value, '"')) {
            // quoted-pair: a backslash keeps the next character as it is (RFC 3261 §25.1).
            return new self($name, preg_replace('/\\\\(.)/s', '$1', substr($value, 1, -1)) ?? '', true);
        }

        return new self($name, $value);
    }

    public function __toString(): string
    {
        return match (true) {
            $this->value === null => $this->name,
            $this->quoted => $this->name . '="' . addcslashes($this->value, '"\\') . '"',
            default => $this->name . '=' . $this->value,
        };
    }
}
