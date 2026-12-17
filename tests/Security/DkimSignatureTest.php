<?php

declare(strict_types=1);

namespace UniversalMime\Tests\Security;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UniversalMime\Security\Dkim\Canonicalization;
use UniversalMime\Security\Dkim\DkimRejection;
use UniversalMime\Security\Dkim\DkimSignature;
use UniversalMime\Security\Dkim\DkimStatus;
use UniversalMime\Security\Dkim\SignedEmail;
use UniversalMime\Security\Dkim\TagList;

/**
 * The DKIM-Signature tags (RFC 6376 §3.5) as the verifier reads them.
 */
final class DkimSignatureTest extends TestCase
{
    private const BASE = ['v' => '1', 'a' => 'rsa-sha256', 'd' => 'example.com', 's' => 'sel', 'h' => 'from:to', 'bh' => 'AAAA', 'b' => 'BBBB'];

    public function testTagsAreReadWithoutCaseWhereTheRfcSaysSo(): void
    {
        $signature = self::parse(['a' => 'RSA-SHA256', 'd' => 'Example.COM', 'i' => 'Bob@Mail.EXAMPLE.com', 'h' => 'From : TO', 'c' => 'Relaxed/RELAXED', 'q' => 'dns/txt:other/thing']);

        $this->assertSame('rsa', $signature->keyType);
        $this->assertSame('example.com', $signature->domain);
        $this->assertSame('mail.example.com', $signature->identityDomain);
        $this->assertSame(['from', 'to'], $signature->signedHeaders);
        $this->assertSame(Canonicalization::Relaxed, $signature->headerForm);
        $this->assertSame(Canonicalization::Relaxed, $signature->bodyForm);
    }

    public function testDefaultsAndOptionalNumbers(): void
    {
        $plain = self::parse([]);
        $headerOnly = self::parse(['c' => 'relaxed', 'a' => 'ed25519-sha256', 'l' => '0', 'x' => '200', 't' => '199']);

        $this->assertSame([Canonicalization::Simple, Canonicalization::Simple, null, null, 'example.com'], [$plain->headerForm, $plain->bodyForm, $plain->bodyLength, $plain->expiration, $plain->identityDomain]);
        $this->assertSame([Canonicalization::Relaxed, Canonicalization::Simple, 0, 200, 'ed25519'], [$headerOnly->headerForm, $headerOnly->bodyForm, $headerOnly->bodyLength, $headerOnly->expiration, $headerOnly->keyType]);
        $this->assertSame(999999999999999999, self::parse(['x' => '999999999999999999'])->expiration);
    }

    /**
     * @return iterable<string, array{array<string, ?string>, DkimStatus}>
     */
    public static function rejected(): iterable
    {
        $permanent = DkimStatus::PermanentError;
        yield 'version 2' => [['v' => '2'], $permanent];
        yield 'SHA-1' => [['a' => 'rsa-sha1'], DkimStatus::Policy];
        yield 'unknown algorithm' => [['a' => 'rsa-sha512'], $permanent];
        yield 'domain with an exclamation mark' => [['d' => 'exa!mple.com'], $permanent];
        yield 'selector with a slash' => [['s' => 'a/b'], $permanent];
        yield 'identity without @' => [['i' => 'example.com'], $permanent];
        yield 'identity in another domain' => [['i' => '@badexample.com'], $permanent];
        yield 'From not signed' => [['h' => 'to:subject'], $permanent];
        yield 'other key retrieval' => [['q' => 'http/well-known'], $permanent];
        yield 'unknown header form' => [['c' => 'loose/simple'], $permanent];
        yield 'unknown body form' => [['c' => 'simple/loose'], $permanent];
        yield 'three forms' => [['c' => 'simple/simple/simple'], $permanent];
        yield 'body hash not base64' => [['bh' => '*'], $permanent];
        yield 'signature not base64' => [['b' => '*'], $permanent];
        yield 'expiry at the signing time' => [['t' => '100', 'x' => '100'], $permanent];
        yield 'expiry before the signing time' => [['t' => '100', 'x' => '99'], $permanent];
        yield 'nineteen digits' => [['t' => '1000000000000000000'], $permanent];
        yield 'length with a sign' => [['l' => '+5'], $permanent];
        yield 'length with text after' => [['l' => '5x'], $permanent];
        yield 'missing body hash' => [['bh' => null], $permanent];
    }

    /**
     * @param array<string, ?string> $tags
     */
    #[DataProvider('rejected')]
    public function testRejected(array $tags, DkimStatus $status): void
    {
        try {
            self::parse($tags);
            $this->fail('Accepted.');
        } catch (DkimRejection $rejection) {
            $this->assertSame($status, $rejection->status);
        }
    }

    public function testSignedTextTakesRepeatedHeadersFromTheLastAndLeavesBOut(): void
    {
        $field = 'DKIM-Signature: v=1; a=rsa-sha256; d=example.com; s=sel; h=from:subject:subject:subject:dkim-signature; bh=AAAA; b=BB BB';
        $other = 'DKIM-Signature: v=1; d=other.example; b=CCCC';
        $email = new SignedEmail("{$other}\r\n{$field}\r\nFrom: a@example.com\r\nSubject: one\r\nSubject: two\r\n\r\nbody\r\n");
        $signature = DkimSignature::parse($field, TagList::parse(substr($field, \strlen('DKIM-Signature:'))) ?? throw new \LogicException());

        $this->assertSame(
            "From: a@example.com\r\nSubject: two\r\nSubject: one\r\n{$other}\r\n"
            . 'DKIM-Signature: v=1; a=rsa-sha256; d=example.com; s=sel; h=from:subject:subject:subject:dkim-signature; bh=AAAA; b=',
            $signature->signedText($email),
        );
    }

    /**
     * @param array<string, ?string> $overrides null removes the tag
     */
    private static function parse(array $overrides): DkimSignature
    {
        $tags = array_filter([...self::BASE, ...$overrides], static fn(?string $value): bool => $value !== null);
        $text = implode('; ', array_map(static fn(string $name, string $value): string => "{$name}={$value}", array_keys($tags), $tags));

        return DkimSignature::parse("DKIM-Signature: {$text}", TagList::parse($text) ?? throw new \LogicException("Unparsable: {$text}"));
    }
}
