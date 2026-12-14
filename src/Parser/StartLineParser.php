<?php

declare(strict_types=1);

namespace UniversalMime\Parser;

use UniversalMime\Attributes\Protocol;
use UniversalMime\Attributes\RFC;
use UniversalMime\Model\StartLine;
use UniversalMime\Wire\Line;

/**
 * Analyse une Start-Line générique (HTTP, SIP, RTSP ou MSRP).
 * La méthode n'est pas comparée à une liste : HTTP et SIP acceptent des extensions.
 */
#[RFC([
    ['7230', 'HTTP Start-Line Syntax'],
    ['3261', 'SIP Start-Line Syntax'],
])]
#[Protocol(['HTTP', 'SIP'])]
final class StartLineParser implements StartLineParserInterface
{
    private const VERSION = '(?<protocol>HTTP|SIP|RTSP)\/(?<version>\d(?:\.\d)?)';

    /**
     * Analyse une start-line brute et retourne un StartLine immuable.
     *
     * @param string $line Ligne brute sans CRLF
     */
    public function parse(string $line): StartLine
    {
        $line = rtrim($line, Line::CRLF);

        if (preg_match('/^' . self::VERSION . ' +(?<status>\d{3})(?: (?<reason>.*))?$/D', $line, $m)) {
            return new StartLine(
                raw: $line,
                type: 'response',
                protocol: $m['protocol'],
                version: $m['version'],
                statusCode: (int) $m['status'],
                reasonPhrase: $m['reason'] ?? '',
            );
        }

        if (preg_match('/^(?<method>[A-Za-z0-9!#$%&\'*+.^_`|~-]+) +(?<target>\S+) +' . self::VERSION . ' *$/D', $line, $m)) {
            return new StartLine(
                raw: $line,
                type: 'request',
                protocol: $m['protocol'],
                version: $m['version'],
                method: $m['method'],
                target: $m['target'],
            );
        }

        // RFC 4975 §9 : "MSRP <transaction> SEND" ou "MSRP <transaction> 200 OK"
        if (preg_match('/^MSRP (?<id>[A-Za-z0-9][A-Za-z0-9.+%=-]{3,31}) (?:(?<status>\d{3})(?: (?<reason>.*))?|(?<method>[A-Z]+))$/D', $line, $m, PREG_UNMATCHED_AS_NULL)) {
            return new StartLine(
                raw: $line,
                type: $m['status'] === null ? 'request' : 'response',
                protocol: 'MSRP',
                method: $m['method'] ?? null,
                statusCode: $m['status'] === null ? null : (int) $m['status'],
                reasonPhrase: $m['status'] === null ? null : $m['reason'] ?? '',
                transactionId: $m['id'],
            );
        }

        return new StartLine($line);
    }
}
