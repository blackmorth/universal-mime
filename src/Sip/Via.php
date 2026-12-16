<?php

declare(strict_types=1);

namespace UniversalMime\Sip;

use UniversalMime\Attributes\RFC;
use UniversalMime\Exception\ParseException;

/**
 * One hop of a Via header: `SIP/2.0/UDP pc33.example.com:5060;branch=z9hG4bK776asdhds;rport`.
 * A header may list several hops, separated by commas.
 */
#[RFC([
    ['3261', '§20.42 Via, §18.2.1 received, §17.2.3 branch'],
    ['3581', 'rport'],
])]
final class Via
{
    /** sent-protocol, LWS allowed around "/", then sent-by, then the parameters. */
    private const HOP = '#^([^\s/]+)\s*/\s*([^\s/]+)\s*/\s*([^\s;]+)\s+([^;\s]+)\s*(?:;(.*))?$#Ds';

    public function __construct(
        public readonly string $transport,       // "UDP", "TCP", "TLS", "WS"…
        public readonly string $host,            // an IPv6 address keeps its brackets: "[2001:db8::9]"
        public readonly ?int $port = null,
        public readonly SipParameters $parameters = new SipParameters(),
        public readonly string $protocol = 'SIP/2.0',
    ) {}

    /**
     * @return list<self> every hop of the value, in order
     *
     * @throws ParseException
     */
    public static function listFromValue(string $value): array
    {
        return array_map(self::fromHop(...), ValueSplitter::split($value, ','));
    }

    /**
     * @throws ParseException
     */
    public static function fromHop(string $hop): self
    {
        if (preg_match(self::HOP, trim($hop), $match) !== 1) {
            throw new ParseException("Invalid Via: {$hop}");
        }
        [$host, $port] = self::hostAndPort($match[4]);

        return new self(
            strtoupper($match[3]),
            $host,
            $port,
            SipParameters::fromString($match[5] ?? '', ';'),
            $match[1] . '/' . $match[2],
        );
    }

    /** The transaction identifier: RFC 3261 branches start with "z9hG4bK". */
    public function branch(): ?string
    {
        return $this->parameters->value('branch');
    }

    /** The source address seen by the next hop, when it differs from the one announced. */
    public function received(): ?string
    {
        return $this->parameters->value('received');
    }

    /**
     * RFC 3581: present without a value in a request, which asks for the response on the source port;
     * with the port seen in the response.
     */
    public function rport(): ?int
    {
        $rport = $this->parameters->value('rport');

        return $rport === null || !ctype_digit($rport) ? null : (int) $rport;
    }

    public function toHeaderValue(): string
    {
        $parameters = $this->parameters->toString(';');

        return $this->protocol . '/' . $this->transport . ' ' . $this->host
            . ($this->port === null ? '' : ':' . $this->port)
            . ($parameters === '' ? '' : ';' . $parameters);
    }

    /**
     * @return array{string, ?int}
     *
     * @throws ParseException
     */
    private static function hostAndPort(string $sentBy): array
    {
        if (preg_match('/^(\[[0-9A-Fa-f:.]+\]|[^:\[\]]+)(?::(\d{1,5}))?$/D', $sentBy, $match) !== 1) {
            throw new ParseException("Invalid Via sent-by: {$sentBy}");
        }

        return [$match[1], isset($match[2]) ? (int) $match[2] : null];
    }
}
