<?php

declare(strict_types=1);

namespace UniversalMime\Security\Dkim;

/**
 * Email brut séparé en headers non décodés et corps : DKIM porte sur ces octets.
 *
 * @internal
 */
final class SignedEmail
{
    public readonly string $body;

    /**
     * Faux si une ligne n'est pas un header, ou contient un CR ou un LF isolé. Un lecteur d'email
     * pourrait y voir d'autres headers que nous, donc un From non signé.
     */
    public readonly bool $hasValidHeaders;

    /** @var array<string, list<string>> headers complets, par nom en minuscules, dans l'ordre du message */
    private readonly array $fields;

    /**
     * @param string $email lignes en CRLF
     */
    public function __construct(string $email)
    {
        // Un email sans aucun header commence directement par la ligne vide.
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
