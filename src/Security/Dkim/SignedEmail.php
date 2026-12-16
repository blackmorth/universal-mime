<?php

declare(strict_types=1);

namespace UniversalMime\Security\Dkim;

/**
 * Raw email split into undecoded headers and body: DKIM covers these octets.
 *
 * @internal
 */
final class SignedEmail
{
    public readonly string $body;

    /**
     * False if a line is not a header, or contains a bare CR or LF. An email reader
     * might see other headers than we do, hence an unsigned From.
     */
    public readonly bool $hasValidHeaders;

    /** @var array<string, list<string>> complete headers, by lowercase name, in message order */
    private readonly array $fields;

    /**
     * @param string $email lignes en CRLF
     */
    public function __construct(string $email)
    {
        // An email without any header starts directly with the empty line.
        [$headerBlock, $this->body] = str_starts_with($email, "\r\n")
            ? ['', substr($email, 2)]
            : explode("\r\n\r\n", $email, 2) + [1 => ''];

        $fields = [];
        $isValid = !preg_match('/\r(?!\n)|(?<!\r)\n/', $headerBlock);
        foreach (preg_split('/\r\n(?![ \t])/', $headerBlock) ?: [] as $field) {
            $isValid = $isValid && preg_match('/^[\x21-\x39\x3B-\x7E]++[ \t]*+:/', $field) === 1;
            $fields[strtolower(rtrim(explode(':', $field, 2)[0]))][] = $field;
        }
        $this->fields = $fields;
        $this->hasValidHeaders = $isValid;
    }

    /**
     * @return list<string>
     */
    public function fields(string $lowerName): array
    {
        return $this->fields[$lowerName] ?? [];
    }
}
