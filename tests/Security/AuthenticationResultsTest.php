<?php

declare(strict_types=1);

namespace UniversalMime\Tests\Security;

use PHPUnit\Framework\TestCase;
use UniversalMime\Exception\WriteException;
use UniversalMime\Security\AuthenticationResults\AuthenticationResult;
use UniversalMime\Security\AuthenticationResults\AuthenticationResults;
use UniversalMime\Security\Dkim\DkimResult;
use UniversalMime\Security\Dkim\DkimStatus;

/** RFC 8601 : les exemples de l'annexe B, sans les commentaires. */
final class AuthenticationResultsTest extends TestCase
{
    public function testExamplesOfAppendixB(): void
    {
        // B.2 (sans la version "1", facultative), B.3, B.4, B.6.
        $this->assertSame('example.org; none', (new AuthenticationResults('example.org', []))->toHeader()->value);
        $this->assertSame('example.com; spf=pass smtp.mailfrom=example.net', (new AuthenticationResults('example.com', [
            new AuthenticationResult('spf', 'pass', properties: ['smtp.mailfrom' => 'example.net']),
        ]))->toHeader()->value);
        $this->assertSame('example.com; auth=pass smtp.auth=sender@example.net; spf=pass smtp.mailfrom=example.net', (new AuthenticationResults('example.com', [
            new AuthenticationResult('auth', 'pass', properties: ['smtp.auth' => 'sender@example.net']),
            new AuthenticationResult('spf', 'pass', properties: ['smtp.mailfrom' => 'example.net']),
        ]))->toHeader()->value);
        $this->assertSame(
            'example.com; dkim=pass reason="good signature" header.i=@mail-router.example.net; dkim=fail reason="bad signature" header.i=@newyork.example.com',
            (new AuthenticationResults('example.com', [
                new AuthenticationResult('dkim', 'pass', 'good signature', ['header.i' => '@mail-router.example.net']),
                new AuthenticationResult('dkim', 'fail', 'bad signature', ['header.i' => '@newyork.example.com']),
            ]))->toHeader()->value
        );
    }

    /** §2.7.1 : résultats de DkimVerifier, "none" sans signature. */
    public function testDkimResults(): void
    {
        $this->assertSame('mx.example.org; dkim=none', AuthenticationResults::ofDkim('mx.example.org')->toHeader()->value);
        $this->assertSame(
            'mx.example.org; dkim=fail reason="body hash mismatch" header.d=example.com header.s=sel1',
            AuthenticationResults::ofDkim('mx.example.org', new DkimResult(DkimStatus::Fail, 'example.com', 'sel1', 'body hash mismatch'))->toHeader()->value
        );
    }

    public function testRefusesWhatTheGrammarForbids(): void
    {
        $this->expectException(WriteException::class);
        (new AuthenticationResults('a', [new AuthenticationResult('dkim', 'pass; spf=pass')]))->toHeader();
    }
}
