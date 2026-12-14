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
        public readonly ?string $protocol = null,     // "HTTP", "SIP", "RTSP", "MSRP"
        public readonly ?string $version = null,      // "1.1"
        public readonly ?string $method = null,       // requête seulement
        public readonly ?string $target = null,       // requête seulement
        public readonly ?int $statusCode = null,      // réponse seulement
        public readonly ?string $reasonPhrase = null, // réponse seulement
        public readonly ?string $transactionId = null, // MSRP seulement
        public readonly ?string $scheme = null,       // requête HTTP/2 ou HTTP/3 : "https"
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

    public static function msrpRequest(string $transactionId, string $method): self
    {
        return new self(
            raw: "MSRP {$transactionId} {$method}",
            type: 'request',
            protocol: 'MSRP',
            method: $method,
            transactionId: $transactionId,
        );
    }

    public static function msrpResponse(string $transactionId, int $statusCode, string $reasonPhrase): self
    {
        return new self(
            raw: "MSRP {$transactionId} {$statusCode} {$reasonPhrase}",
            type: 'response',
            protocol: 'MSRP',
            statusCode: $statusCode,
            reasonPhrase: $reasonPhrase,
            transactionId: $transactionId,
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
