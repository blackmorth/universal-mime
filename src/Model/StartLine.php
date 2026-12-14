<?php

declare(strict_types=1);

namespace UniversalMime\Model;

use UniversalMime\Attributes\Protocol;

/**
 * Représente une ligne de démarrage générique (HTTP/SIP/RTSP…)
 * Peut représenter :
 *   - Request :   "INVITE sip:user@domain SIP/2.0"
 *   - Response :  "SIP/2.0 200 OK"
 *
 * $protocol est null quand la ligne n'a pas été reconnue.
 */
#[Protocol(['HTTP', 'SIP'])]
final class StartLine
{
    public function __construct(
        public readonly string $raw,
        public readonly string $type = 'unknown',
        public readonly ?string $protocol = null,     // "HTTP", "SIP", "RTSP"
        public readonly ?string $version = null,      // "1.1"
        public readonly ?string $method = null,       // requête seulement
        public readonly ?string $target = null,       // requête seulement
        public readonly ?int $statusCode = null,      // réponse seulement
        public readonly ?string $reasonPhrase = null, // réponse seulement
    ) {
    }

    public static function request(string $method, string $target, string $protocol, string $version): self
    {
        return new self(
            raw: "{$method} {$target} {$protocol}/{$version}",
            type: 'request',
            protocol: $protocol,
            version: $version,
            method: $method,
            target: $target,
        );
    }

    public static function response(string $protocol, string $version, int $statusCode, string $reasonPhrase): self
    {
        return new self(
            raw: "{$protocol}/{$version} {$statusCode} {$reasonPhrase}",
            type: 'response',
            protocol: $protocol,
            version: $version,
            statusCode: $statusCode,
            reasonPhrase: $reasonPhrase,
        );
    }
}
