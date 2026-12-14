<?php

declare(strict_types=1);

namespace UniversalMime\Http;

use UniversalMime\Attributes\RFC;
use UniversalMime\Exception\ParseException;
use UniversalMime\Exception\WriteException;
use UniversalMime\Model\Header;
use UniversalMime\Model\HeaderBag;
use UniversalMime\Model\Message;
use UniversalMime\Model\StartLine;

/**
 * Traduit les champs HTTP/2 et HTTP/3, où la start-line devient des pseudo-headers
 * (":method"…), vers le modèle commun et inversement.
 *
 * Les contrôles sont stricts : un champ mal formé, recopié dans un message HTTP/1.1, y
 * permettrait d'injecter une requête ("request smuggling").
 *
 * @internal
 */
#[RFC([
    ['9113', 'HTTP/2: HTTP Fields and Control Data (sections 8.2 and 8.3)'],
    ['9114', 'HTTP/3: HTTP Fields and Control Data (sections 4.2 and 4.3)'],
])]
final class HttpFields
{
    /** Propres à une connexion HTTP/1.1, interdits au-delà. */
    private const CONNECTION_FIELDS = ['connection', 'keep-alive', 'proxy-connection', 'transfer-encoding', 'upgrade'];

    private const TOKEN = '/^[!#$%&\'*+.^_`|~0-9a-z-]+$/D';

    private function __construct(
        public readonly StartLine $startLine,
        public readonly HeaderBag $headers,
    ) {
    }

    /**
     * @param Header[] $fields
     */
    public static function read(array $fields, string $version): self
    {
        $pseudo = [];
        $headers = [];

        foreach ($fields as $field) {
            if (!str_starts_with($field->name, ':')) {
                $headers[] = self::checked($field);
                continue;
            }
            if ($headers !== [] || isset($pseudo[$field->name])) {
                throw new ParseException("Pseudo-header {$field->name} répété ou mal placé.");
            }
            self::checkValue($field);
            $pseudo[$field->name] = $field->value;
        }

        $bag = new HeaderBag($headers);
        if (isset($pseudo[':status'])) {
            return new self(self::response($pseudo, $version), self::withJoinedCookies($bag));
        }

        return new self(
            self::request($pseudo, $version),
            self::withHost(self::withJoinedCookies($bag), $pseudo[':authority'] ?? null)
        );
    }

    /**
     * @param Header[] $fields
     */
    public static function readTrailers(array $fields): HeaderBag
    {
        return new HeaderBag(array_map(self::checked(...), $fields));
    }

    /**
     * @return list<Header>
     */
    public static function write(Message $message, HeaderBag $headers, string $defaultScheme): array
    {
        $startLine = $message->startLine;
        if ($startLine?->protocol !== 'HTTP') {
            throw new WriteException('Seul un message HTTP peut être écrit en HTTP/2 ou HTTP/3.');
        }

        if ($startLine->statusCode !== null) {
            return [new Header(':status', \sprintf('%03d', $startLine->statusCode)), ...self::plain($headers)];
        }

        $method = $startLine->method ?? '';
        $target = $startLine->target ?? '';
        $host = $headers->get('Host')?->value;
        $fields = [new Header(':method', $method)];

        if ($method === 'CONNECT') {
            $fields[] = new Header(':authority', $target);
        } else {
            if (!str_starts_with($target, '/') && $target !== '*') {
                throw new WriteException('La cible doit être un chemin ou "*" ; mettre l\'hôte dans le header Host.');
            }
            $fields[] = new Header(':scheme', $startLine->scheme ?? $defaultScheme);
            if ($host !== null) {
                $fields[] = new Header(':authority', $host);
            }
            $fields[] = new Header(':path', $target);
        }

        foreach ($fields as $field) {
            self::checkWritable($field);
        }

        return [...$fields, ...self::plain($headers->without('Host'))];
    }

    /**
     * @return list<Header>
     */
    public static function plain(HeaderBag $headers): array
    {
        // RFC 9110 §7.6.1 : Connection nomme d'autres champs propres à la connexion.
        $dropped = self::CONNECTION_FIELDS;
        foreach ($headers->all('Connection') as $connection) {
            array_push($dropped, ...array_map(trim(...), explode(',', strtolower($connection->value))));
        }

        $fields = [];
        foreach ($headers as $header) {
            $name = $header->lowerName();
            if (\in_array($name, $dropped, true) || ($name === 'te' && strtolower(trim($header->value)) !== 'trailers')) {
                continue;
            }

            $field = new Header($name, trim($header->value, " \t"));
            if (!preg_match(self::TOKEN, $name)) {
                throw new WriteException('Nom de header invalide : ' . json_encode($header->name));
            }
            self::checkWritable($field);
            $fields[] = $field;
        }

        return $fields;
    }

    /**
     * @param array<string, string> $pseudo
     */
    private static function response(array $pseudo, string $version): StartLine
    {
        $status = $pseudo[':status'];
        if (\count($pseudo) !== 1 || !preg_match('/^[1-9]\d{2}$/D', $status)) {
            throw new ParseException('Pseudo-headers de réponse invalides.');
        }

        return new StartLine(
            raw: "HTTP/{$version} {$status}",
            type: 'response',
            protocol: 'HTTP',
            version: $version,
            statusCode: (int) $status,
            reasonPhrase: '', // n'existe plus depuis HTTP/2
        );
    }

    /**
     * @param array<string, string> $pseudo
     */
    private static function request(array $pseudo, string $version): StartLine
    {
        $method = $pseudo[':method'] ?? '';
        $isConnect = $method === 'CONNECT';
        $expected = $isConnect ? [':method', ':authority'] : [':method', ':scheme', ':path'];
        $allowed = [...$expected, ':authority'];

        if (array_diff($expected, array_keys($pseudo)) !== [] || array_diff(array_keys($pseudo), $allowed) !== []) {
            throw new ParseException('Pseudo-headers de requête manquants ou inconnus.');
        }

        $target = $pseudo[$isConnect ? ':authority' : ':path'];
        if (!preg_match('/^[!#$%&\'*+.^_`|~0-9A-Za-z-]+$/D', $method) || !preg_match('/^[^\x00-\x20\x7F]+$/D', $target)) {
            throw new ParseException('Méthode ou cible invalide.');
        }

        return new StartLine(
            raw: "{$method} {$target} HTTP/{$version}",
            type: 'request',
            protocol: 'HTTP',
            version: $version,
            method: $method,
            target: $target,
            scheme: $pseudo[':scheme'] ?? null,
        );
    }

    /**
     * Le modèle garde l'hôte dans Host, comme en HTTP/1.1.
     */
    private static function withHost(HeaderBag $headers, ?string $authority): HeaderBag
    {
        if ($authority === null) {
            return $headers;
        }

        foreach ($headers->all('host') as $host) {
            if (strtolower($host->value) !== strtolower($authority)) {
                throw new ParseException('Host et :authority se contredisent.');
            }
        }

        return new HeaderBag([new Header('host', $authority), ...$headers->without('host')->headers()]);
    }

    /**
     * Cookie peut être découpé pour mieux se compresser (RFC 9113 §8.2.3).
     */
    private static function withJoinedCookies(HeaderBag $headers): HeaderBag
    {
        $cookies = array_map(static fn (Header $h): string => $h->value, $headers->all('cookie'));

        return \count($cookies) < 2 ? $headers : $headers->with('cookie', implode('; ', $cookies));
    }

    private static function checked(Header $field): Header
    {
        if (!preg_match(self::TOKEN, $field->name)) {
            throw new ParseException('Nom de header HTTP invalide : ' . json_encode($field->name, JSON_INVALID_UTF8_SUBSTITUTE));
        }
        if (
            \in_array($field->name, self::CONNECTION_FIELDS, true)
            || ($field->name === 'te' && strtolower($field->value) !== 'trailers')
        ) {
            throw new ParseException("Header {$field->name} interdit après HTTP/1.1.");
        }
        self::checkValue($field);

        return $field;
    }

    private static function checkValue(Header $field): void
    {
        if (!self::isValidValue($field->value)) {
            throw new ParseException("Valeur invalide dans le header {$field->name}.");
        }
    }

    private static function checkWritable(Header $field): void
    {
        if (!self::isValidValue($field->value)) {
            throw new WriteException("Valeur invalide dans le header {$field->name}.");
        }
    }

    private static function isValidValue(string $value): bool
    {
        return !preg_match('/[\r\n\x00]|^[ \t]|[ \t]$/D', $value);
    }
}
