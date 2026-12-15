<?php

declare(strict_types=1);

namespace UniversalMime\Email;

use UniversalMime\Attributes\RFC;
use UniversalMime\Exception\InvalidAddressException;

/**
 * Accepte aussi les formes anciennes de la RFC 5322 §4.4 : entrées vides ("a@b,,c@d") et
 * route avant l'adresse ("<@relais:a@b>").
 *
 * @internal
 */
#[RFC([
    ['5322', 'Internet Message Format (Address Specification, section 3.4)'],
])]
final class AddressListParser
{
    private const TOKEN = '/\G(?:
        [ \t\r\n]++
        | (?<comment>\((?:[^()\\\\]++|\\\\.|(?&comment))*+\))
        | "(?:[^"\\\\]++|\\\\.)*+"
        | \[[^\[\]]*+\]
        | [<>:;,]
        | [^\s()<>\[\]:;,"]++
    )/xs';

    /** @var list<string> */
    private array $tokens = [];
    private int $position = 0;

    public function __construct(string $headerValue)
    {
        for ($offset = 0, $length = \strlen($headerValue); $offset < $length; $offset += \strlen($match[0])) {
            if (!preg_match(self::TOKEN, $headerValue, $match, 0, $offset)) {
                throw $this->invalid();
            }
            // Un commentaire sépare les mots comme un espace.
            $this->tokens[] = trim($match[0]) === '' || $match[0][0] === '(' ? ' ' : $match[0];
        }
    }

    /**
     * @return list<Address|AddressGroup>
     */
    public function parse(): array
    {
        $entries = [];
        while ($this->position < \count($this->tokens)) {
            $words = $this->words();

            if ($this->accept(':')) {
                $entries[] = new AddressGroup($this->text($words), $this->groupMembers());
                $this->endOfEntry();
                continue;
            }

            $address = $this->mailbox($words);
            $this->endOfEntry();
            if ($address !== null) {
                $entries[] = $address;
            }
        }

        return $entries;
    }

    /**
     * @return list<Address>
     */
    private function groupMembers(): array
    {
        $members = [];
        while (true) {
            $address = $this->mailbox($this->words());
            if ($address !== null) {
                $members[] = $address;
            }
            $this->skipSpaces();
            if ($this->accept(';')) {
                return $members;
            }
            if (!$this->accept(',')) {
                throw $this->invalid();
            }
        }
    }

    /**
     * @param list<string> $words ce qui précède un éventuel "<"
     */
    private function mailbox(array $words): ?Address
    {
        if (!$this->accept('<')) {
            $email = $this->email($words);

            return $email === '' ? null : new Address($email);
        }

        $email = $this->email($this->words());
        if (str_starts_with($email, '@')) {
            // Route obsolète, à ignorer : "@relais1,@relais2:"
            while ($this->accept(',')) {
                $this->words();
            }
            if (!$this->accept(':')) {
                throw $this->invalid();
            }
            $email = $this->email($this->words());
        }
        if (!$this->accept('>')) {
            throw $this->invalid();
        }

        return new Address($email, $this->text($words));
    }

    /**
     * @return list<string>
     */
    private function words(): array
    {
        $words = [];
        while (isset($this->tokens[$this->position]) && !str_contains('<>:;,', $this->tokens[$this->position])) {
            $words[] = $this->tokens[$this->position++];
        }

        return $words;
    }

    private function accept(string $special): bool
    {
        if (($this->tokens[$this->position] ?? null) !== $special) {
            return false;
        }
        $this->position++;

        return true;
    }

    private function skipSpaces(): void
    {
        while (($this->tokens[$this->position] ?? null) === ' ') {
            $this->position++;
        }
    }

    private function endOfEntry(): void
    {
        $this->skipSpaces();
        if (isset($this->tokens[$this->position]) && !$this->accept(',')) {
            throw $this->invalid();
        }
    }

    /**
     * Les espaces sont permis autour des "." et du "@", mais deux mots ne font pas une adresse.
     *
     * @param list<string> $words
     */
    private function email(array $words): string
    {
        $email = '';
        $isSeparated = false;
        foreach ($words as $word) {
            if ($word === ' ') {
                $isSeparated = $email !== '';
                continue;
            }
            if ($isSeparated && !preg_match('/[.@]$/D', $email) && !preg_match('/^[.@]/', $word)) {
                throw $this->invalid();
            }
            $email .= $word;
            $isSeparated = false;
        }

        return $email;
    }

    /**
     * @param list<string> $words
     */
    private function text(array $words): string
    {
        $text = implode('', array_map(
            static fn (string $word): string => $word[0] === '"'
                ? (preg_replace('/\\\\(.)/s', '$1', substr($word, 1, -1)) ?? $word)
                : $word,
            $words
        ));

        return trim(preg_replace('/[ \t]{2,}/', ' ', $text) ?? $text);
    }

    private function invalid(): InvalidAddressException
    {
        return new InvalidAddressException('Liste d\'adresses invalide.');
    }
}
