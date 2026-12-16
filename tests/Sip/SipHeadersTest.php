<?php

declare(strict_types=1);

namespace UniversalMime\Tests\Sip;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UniversalMime\Exception\ParseException;
use UniversalMime\Model\Header;
use UniversalMime\Model\HeaderBag;
use UniversalMime\Sip\Authentication;
use UniversalMime\Sip\CSeq;
use UniversalMime\Sip\SipAddress;
use UniversalMime\Sip\SipHeaders;
use UniversalMime\Sip\SipParameter;
use UniversalMime\Sip\SipParameters;
use UniversalMime\Sip\Via;
use UniversalMime\UniversalMime;

final class SipHeadersTest extends TestCase
{
    private const FIXTURES = __DIR__ . '/../fixtures';

    public function testInviteOfRfc3261(): void
    {
        $sip = SipHeaders::of(UniversalMime::parse((string) file_get_contents(self::FIXTURES . '/rfc3261/24.2-f1.msg')));

        $this->assertSame('UDP', $sip->topVia()?->transport);
        $this->assertSame('pc33.atlanta.com', $sip->topVia()->host);
        $this->assertSame('z9hG4bKnashds8', $sip->topVia()->branch());
        $this->assertSame(314159, $sip->cseq()?->sequence);
        $this->assertSame('INVITE', $sip->cseq()->method);
        $this->assertSame('1928301774', $sip->from()?->tag());
        $this->assertSame('Alice', $sip->from()->displayName);
        $this->assertSame('sip:bob@biloxi.com', $sip->to()?->uri);
        $this->assertNull($sip->to()->tag());
        $this->assertSame(['sip:alice@pc33.atlanta.com'], array_map(static fn(SipAddress $contact): string => $contact->uri, $sip->contacts()));
        $this->assertSame('a84b4c76e66710', $sip->callId());
        $this->assertSame(70, $sip->maxForwards());
    }

    public function testViasAreListedNearestFirstAcrossHeaders(): void
    {
        $sip = SipHeaders::of(UniversalMime::parse((string) file_get_contents(self::FIXTURES . '/rfc4475/transports.dat')));

        $this->assertSame(['UDP', 'SCTP', 'TLS', 'UNKNOWN', 'TCP'], array_map(static fn(Via $via): string => $via->transport, $sip->vias()));
    }

    /** RFC 4475 §3.1.1.1: whitespace everywhere it is allowed, names in any case. */
    public function testWhitespaceTortureTest(): void
    {
        $sip = SipHeaders::of(UniversalMime::parse((string) file_get_contents(self::FIXTURES . '/rfc4475/wsinv.dat')));
        $vias = $sip->vias();

        $this->assertCount(3, $vias);
        $this->assertSame('390skdjuw', $vias[0]->branch());
        $this->assertSame('spindle.example.com', $vias[1]->host);
        $this->assertSame('z9hG4bK9ikj8', $vias[1]->branch());
        $this->assertSame('192.168.255.111', $vias[2]->host);
        $this->assertSame('J Rosenberg \\"', $sip->from()?->displayName);
        $this->assertSame('98asjd8', $sip->from()->tag());
        $this->assertSame('1918181833n', $sip->to()?->tag());
        $this->assertSame('sip:vivekg@chair-dnrc.example.com', $sip->to()->uri);
        $this->assertSame(9, $sip->cseq()?->sequence);
        $this->assertSame(68, $sip->maxForwards());
    }

    public function testViaWithIpv6PortAndRport(): void
    {
        $via = Via::fromHop('SIP/2.0/tcp [2001:db8::9]:5061;branch=z9hG4bK74b;rport=5070;received=192.0.2.4');

        $this->assertSame('TCP', $via->transport);
        $this->assertSame('[2001:db8::9]', $via->host);
        $this->assertSame(5061, $via->port);
        $this->assertSame(5070, $via->rport());
        $this->assertSame('192.0.2.4', $via->received());
        $this->assertNull(Via::fromHop('SIP/2.0/UDP a.example.com;rport')->rport());
        $this->assertTrue(Via::fromHop('SIP/2.0/UDP a.example.com;rport')->parameters->has('RPORT'));
    }

    public function testRoutesKeepEveryEntryAndUriParameters(): void
    {
        $headers = new HeaderBag([
            new Header('Record-Route', '<sip:p2.example.com;lr>, <sip:p1.example.com;lr>'),
            new Header('Record-Route', '"Proxy, the third" <sip:p3.example.com;lr>'),
            new Header('Route', '<sip:p1.example.com;lr>'),
        ]);
        $sip = SipHeaders::of($headers);

        $this->assertSame(
            ['sip:p2.example.com;lr', 'sip:p1.example.com;lr', 'sip:p3.example.com;lr'],
            array_map(static fn(SipAddress $route): string => $route->uri, $sip->recordRoutes()),
        );
        $this->assertSame('Proxy, the third', $sip->recordRoutes()[2]->displayName);
        $this->assertCount(1, $sip->routes());
    }

    public function testParametersOfAnAddressWithoutBracketsBelongToTheHeader(): void
    {
        $address = SipAddress::fromValue('sip:caller@example.org;tag=33242');

        $this->assertSame('sip:caller@example.org', $address->uri);
        $this->assertSame('33242', $address->tag());
        $this->assertSame('<sip:caller@example.org>;tag=33242', $address->toHeaderValue());
    }

    public function testWildcardContact(): void
    {
        $contacts = SipHeaders::of(new HeaderBag([new Header('Contact', '*')]))->contacts();

        $this->assertSame('*', $contacts[0]->uri);
        $this->assertSame('*', $contacts[0]->toHeaderValue());
    }

    public function testDigestCredentialsOfRfc3261KeepTheirQuoting(): void
    {
        $value = 'Digest username="bob", realm="biloxi.com", nonce="dcd98b7102dd2f0e8b11d0f600bfb0c093", '
            . 'uri="sip:bob@biloxi.com", qop=auth, nc=00000001, cnonce="0a4f113b", '
            . 'response="6629fae49393a05397450978507c4ef1", opaque="5ccc069c403ebaf9f0171e9517f40e41"';
        $sip = SipHeaders::of(new HeaderBag([new Header('Authorization', $value)]));

        $credentials = $sip->authentication('Authorization')[0];
        $this->assertSame('Digest', $credentials->scheme);
        $this->assertSame('biloxi.com', $credentials->parameter('realm'));
        $this->assertSame('auth', $credentials->parameter('QOP'));
        $this->assertSame($value, $credentials->toHeaderValue());
        $this->assertSame([], $sip->authentication('WWW-Authenticate'));
    }

    public function testBearerToken(): void
    {
        $bearer = Authentication::fromValue('Bearer mF_9.B5f-4.1JqM');

        $this->assertSame('mF_9.B5f-4.1JqM', $bearer->token68);
        $this->assertSame('Bearer mF_9.B5f-4.1JqM', $bearer->toHeaderValue());
        $this->assertSame('Negotiate', Authentication::fromValue('Negotiate')->toHeaderValue());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function headerValues(): array
    {
        return [
            'via' => ['SIP/2.0/UDP pc33.atlanta.com:5060;branch=z9hG4bKnashds8;rport;received=192.0.2.1'],
            'address' => ['"Bob \\"the builder\\"" <sip:bob@biloxi.com;transport=tcp>;tag=a6c85cf;+sip.instance="<urn:uuid:f81d4fae>"'],
            'cseq' => ['314159 INVITE'],
        ];
    }

    #[DataProvider('headerValues')]
    public function testValuesAreWrittenBackAsRead(string $value): void
    {
        $written = match (true) {
            str_starts_with($value, 'SIP/') => Via::fromHop($value)->toHeaderValue(),
            str_starts_with($value, '"') => SipAddress::fromValue($value)->toHeaderValue(),
            default => CSeq::fromValue($value)->toHeaderValue(),
        };

        $this->assertSame($value, $written);
    }

    public function testBuiltValuesAreQuotedOnlyWhenNeeded(): void
    {
        $address = new SipAddress('sip:alice@atlanta.com', 'Alice', new SipParameters([SipParameter::of('tag', '1928301774'), SipParameter::of('note', 'two words'), SipParameter::of('lr')]));

        $this->assertSame('"Alice" <sip:alice@atlanta.com>;tag=1928301774;note="two words";lr', $address->toHeaderValue());
    }

    /**
     * @return array<string, array{callable(): mixed}>
     */
    public static function malformed(): array
    {
        return [
            'via without host' => [static fn(): Via => Via::fromHop('SIP/2.0/UDP')],
            'via with a bad port' => [static fn(): Via => Via::fromHop('SIP/2.0/UDP host:port')],
            'cseq without method' => [static fn(): CSeq => CSeq::fromValue('12')],
            'cseq beyond 32 bits' => [static fn(): CSeq => CSeq::fromValue('4294967296 INVITE')],
            'unclosed bracket' => [static fn(): SipAddress => SipAddress::fromValue('Bob <sip:bob@biloxi.com')],
            'empty authentication' => [static fn(): Authentication => Authentication::fromValue('')],
        ];
    }

    /**
     * @param callable(): mixed $read
     */
    #[DataProvider('malformed')]
    public function testMalformedValuesAreRefused(callable $read): void
    {
        $this->expectException(ParseException::class);
        $read();
    }

    public function testMissingHeadersGiveNothing(): void
    {
        $sip = SipHeaders::of(new HeaderBag([new Header('Max-Forwards', 'seventy')]));

        $this->assertNull($sip->topVia());
        $this->assertNull($sip->cseq());
        $this->assertNull($sip->from());
        $this->assertNull($sip->to());
        $this->assertNull($sip->callId());
        $this->assertNull($sip->maxForwards());
        $this->assertSame([], $sip->vias());
    }
}
