<?php

declare(strict_types=1);

namespace UniversalMime\Model;

use UniversalMime\Attributes\RFC;
use UniversalMime\Exception\WriteException;
use UniversalMime\Wire\Header\Charset;

/**
 * Parameter of a structured header. The value is always UTF-8; $charset keeps
 * the charset announced by the sender.
 */
#[RFC([
    ['2231', 'MIME Parameter Value and Parameter Value Continuations'],
])]
final class Parameter
{
    private const TOKEN = '/^[A-Za-z0-9!#$%&\'*+.^_`{|}~-]+$/D';

    /** Beyond this, a value split into segments leaves folding 76-character lines. */
    private const SEGMENT_LENGTH = 60;

    public function __construct(
        public readonly string $name,
        public readonly string $value,
        public readonly ?string $charset = null,
        public readonly ?string $language = null,
    ) {
    }

    public function lowerName(): string
    {
        return strtolower($this->name);
    }

    public function hasExtended(): bool
    {
        return $this->charset !== null || $this->language !== null;
    }

    /**
     * "name=value" form: token, quoted-string, or RFC 2231 extended form if the value
     * is not printable ASCII.
     *
     * @param bool $continuations splits a long value into "name*0", "name*1"… segments
     *                            (RFC 2231 §3) so that the header can fold. Mail
     *                            only: HTTP rejects them (RFC 8187 §3.2, RFC 7578 §4.2).
     */
    public function toHeaderString(bool $continuations = false): string
    {
        if (!preg_match(self::TOKEN, $this->name)) {
            throw new WriteException("Invalid parameter name: {$this->name}");
        }

        $extended = $this->language !== null || preg_match('/[^\x20-\x7E]/', $this->value);
        $segments = $continuations ? $this->segments($extended) : [$this->value];
        $single = \count($segments) === 1;

        $fields = [];
        foreach ($segments as $index => $segment) {
            $name = $single ? $this->name : "{$this->name}*{$index}";
            $fields[] = $extended ? $this->extendedField($name, $segment, $index === 0) : $this->plainField($name, $segment);
        }

        return implode('; ', $fields);
    }

    /** RFC 2231 §4: only the first segment carries the charset and language. */
    private function extendedField(string $name, string $segment, bool $first): string
    {
        if (!$first) {
            return "{$name}*=" . rawurlencode($segment);
        }
        $charset = preg_match('//u', $this->value) ? 'UTF-8' : '';

        return \sprintf("%s*=%s'%s'%s", $name, $charset, rawurlencode($this->language ?? ''), rawurlencode($segment));
    }

    private function plainField(string $name, string $segment): string
    {
        return preg_match(self::TOKEN, $segment)
            ? "{$name}={$segment}"
            : \sprintf('%s="%s"', $name, addcslashes($segment, '"\\'));
    }

    /**
     * Splits the value between two characters, never inside a UTF-8 character: each
     * segment decodes on its own for readers that do not join the octets.
     *
     * @return list<string>
     */
    private function segments(bool $extended): array
    {
        // Few readers join a segmented boundary; RFC 2046 §5.1.1 caps it at 70 octets.
        if ($this->lowerName() === 'boundary') {
            return [$this->value];
        }
        $characters = preg_match('//u', $this->value) ? mb_str_split($this->value) : str_split($this->value);
        $segments = [''];
        $length = 0;
        foreach ($characters as $character) {
            $size = $extended ? \strlen(rawurlencode($character)) : \strlen($character);
            if ($length + $size > self::SEGMENT_LENGTH && end($segments) !== '') {
                $segments[] = '';
                $length = 0;
            }
            $segments[array_key_last($segments)] .= $character;
            $length += $size;
        }

        return $segments;
    }

    /**
     * @param Parameter[] $parameters
     */
    public static function appendTo(string $mainValue, array $parameters, bool $continuations = false): string
    {
        foreach ($parameters as $parameter) {
            $mainValue .= '; ' . $parameter->toHeaderString($continuations);
        }

        return $mainValue;
    }

    /**
     * When a parameter exists in several forms, the extended form wins whatever
     * the order (RFC 6266 §4.3); for equal forms, the first is kept.
     *
     * @param string[] $parameterStrings
     * @return Parameter[]
     */
    public static function parseParameters(array $parameterStrings): array
    {
        $plain = [];
        $extended = [];
        /** @var array<string, array<int, array{value: string, extended: bool}>> $continuations */
        $continuations = [];
        $names = [];

        foreach ($parameterStrings as $parameterString) {
            $eqPos = strpos($parameterString, '=');
            if ($eqPos === false) {
                continue;
            }

            $rawName = trim(substr($parameterString, 0, $eqPos));
            $value = self::unquote(substr($parameterString, $eqPos + 1));

            if (!preg_match('/^(?<base>[A-Za-z0-9!#$%&\'+.^_`{|}~-]+)(?:\*(?<index>\d{1,9}))?(?<extended>\*)?$/D', $rawName, $m, PREG_UNMATCHED_AS_NULL)) {
                continue;
            }

            $name = (string) $m['base'];
            // Prefix: PHP would turn a key like "1" into an integer.
            $key = '$' . strtolower($name);
            $names[$key] ??= $name;

            if ($m['index'] !== null) {
                $continuations[$key][(int) $m['index']] ??= ['value' => $value, 'extended' => $m['extended'] !== null];
            } elseif ($m['extended'] !== null) {
                $extended[$key] ??= self::fromSegments($name, [['value' => $value, 'extended' => true]]);
            } else {
                $plain[$key] ??= new self($name, $value);
            }
        }

        $parameters = [];
        foreach ($names as $key => $name) {
            $parameter = $extended[$key]
                ?? (isset($continuations[$key][0]) ? self::fromSegments($name, $continuations[$key]) : null)
                ?? $plain[$key]
                ?? null;

            if ($parameter !== null) {
                $parameters[] = $parameter;
            }
        }

        return $parameters;
    }

    /**
     * Joins the "name*0", "name*1*"… segments. The charset is announced only by the
     * first, and a character may be split between two segments: conversion therefore
     * happens at the end. A missing segment stops the joining (RFC 2231 §3).
     *
     * @param array<int, array{value: string, extended: bool}> $segments
     */
    private static function fromSegments(string $name, array $segments): self
    {
        $bytes = '';
        $charset = null;
        $language = null;

        for ($index = 0; isset($segments[$index]); $index++) {
            ['value' => $value, 'extended' => $isExtended] = $segments[$index];

            if ($index === 0 && $isExtended) {
                $announced = explode("'", $value, 3);
                if (\count($announced) === 3) {
                    [$charset, $language, $value] = $announced;
                }
            }

            $bytes .= $isExtended ? rawurldecode($value) : $value;
        }

        return new self(
            $name,
            Charset::toUtf8($bytes, $charset),
            $charset === '' ? null : $charset,
            $language === null || $language === '' ? null : rawurldecode($language)
        );
    }

    private static function unquote(string $value): string
    {
        $value = trim($value);

        if (\strlen($value) < 2 || $value[0] !== '"' || !str_ends_with($value, '"')) {
            return $value;
        }

        // quoted-pair: "\" protects any character
        return preg_replace('/\\\\(.)/s', '$1', substr($value, 1, -1)) ?? $value;
    }
}
