<?php

declare(strict_types=1);

namespace UniversalMime\Sip;

use UniversalMime\Attributes\RFC;
use UniversalMime\Exception\ParseException;
use UniversalMime\Model\Entity;
use UniversalMime\Model\HeaderBag;

/**
 * The SIP headers of a message as values: `SipHeaders::of($invite)->topVia()?->branch()`.
 * Read on demand from the HeaderBag, which stays the model: a malformed header throws only when
 * asked for. Compact forms (`v:`, `m:`…) are expanded when a SIP message is read.
 */
#[RFC([
    ['3261', '§20 Header Fields'],
])]
final class SipHeaders
{
    private function __construct(private readonly HeaderBag $headers) {}

    public static function of(Entity|HeaderBag $source): self
    {
        return new self($source instanceof HeaderBag ? $source : $source->headers());
    }

    /**
     * Every hop, the nearest first: the one the response goes back through.
     *
     * @return list<Via>
     *
     * @throws ParseException
     */
    public function vias(): array
    {
        return $this->each('Via', Via::listFromValue(...));
    }

    /**
     * @throws ParseException
     */
    public function topVia(): ?Via
    {
        $first = $this->headers->get('Via');

        return $first === null ? null : Via::listFromValue($first->value)[0] ?? null;
    }

    /**
     * @throws ParseException
     */
    public function cseq(): ?CSeq
    {
        $header = $this->headers->get('CSeq');

        return $header === null ? null : CSeq::fromValue($header->value);
    }

    public function callId(): ?string
    {
        return $this->headers->get('Call-ID')?->value;
    }

    /** Null when missing or not a number. */
    public function maxForwards(): ?int
    {
        $value = trim($this->headers->get('Max-Forwards')->value ?? '');

        return ctype_digit($value) ? (int) $value : null;
    }

    /**
     * @throws ParseException
     */
    public function from(): ?SipAddress
    {
        $header = $this->headers->get('From');

        return $header === null ? null : SipAddress::fromValue($header->value);
    }

    /**
     * @throws ParseException
     */
    public function to(): ?SipAddress
    {
        $header = $this->headers->get('To');

        return $header === null ? null : SipAddress::fromValue($header->value);
    }

    /**
     * @return list<SipAddress>
     *
     * @throws ParseException
     */
    public function contacts(): array
    {
        return $this->each('Contact', SipAddress::listFromValue(...));
    }

    /**
     * @return list<SipAddress>
     *
     * @throws ParseException
     */
    public function routes(): array
    {
        return $this->each('Route', SipAddress::listFromValue(...));
    }

    /**
     * @return list<SipAddress>
     *
     * @throws ParseException
     */
    public function recordRoutes(): array
    {
        return $this->each('Record-Route', SipAddress::listFromValue(...));
    }

    /**
     * Credentials (Authorization, Proxy-Authorization) or challenges (WWW-Authenticate,
     * Proxy-Authenticate), one per header.
     *
     * @return list<Authentication>
     *
     * @throws ParseException
     */
    public function authentication(string $headerName): array
    {
        return array_map(
            static fn($header): Authentication => Authentication::fromValue($header->value),
            array_values($this->headers->all($headerName)),
        );
    }

    /**
     * @template T
     * @param callable(string): list<T> $read
     * @return list<T>
     */
    private function each(string $name, callable $read): array
    {
        $values = [];
        foreach ($this->headers->all($name) as $header) {
            array_push($values, ...$read($header->value));
        }

        return $values;
    }
}
