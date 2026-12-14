<?php

declare(strict_types=1);

namespace UniversalMime\Tests\Security;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use UniversalMime\Security\Dkim\DkimResult;
use UniversalMime\Security\Dkim\DkimStatus;
use UniversalMime\Security\Dkim\TxtRecordResolver;
use UniversalMime\Security\DkimSigner;
use UniversalMime\Security\DkimVerifier;

#[RequiresPhpExtension('openssl')]
final class DkimVerifierTest extends TestCase
{
    /** RFC 8463, annexe A.3 : une signature Ed25519 et une RSA. */
    private const RFC_8463 = <<<'EMAIL'
        DKIM-Signature: v=1; a=ed25519-sha256; c=relaxed/relaxed;
         d=football.example.com; i=@football.example.com;
         q=dns/txt; s=brisbane; t=1528637909; h=from : to :
         subject : date : message-id : from : subject : date;
         bh=2jUSOH9NhtVGCQWNr9BrIAPreKQjO6Sn7XIkfJVOzv8=;
         b=/gCrinpcQOoIfuHNQIbq4pgh9kyIK3AQUdt9OdqQehSwhEIug4D11Bus
         Fa3bT3FY5OsU7ZbnKELq+eXdp1Q1Dw==
        DKIM-Signature: v=1; a=rsa-sha256; c=relaxed/relaxed;
         d=football.example.com; i=@football.example.com;
         q=dns/txt; s=test; t=1528637909; h=from : to : subject :
         date : message-id : from : subject : date;
         bh=2jUSOH9NhtVGCQWNr9BrIAPreKQjO6Sn7XIkfJVOzv8=;
         b=F45dVWDfMbQDGHJFlXUNB2HKfbCeLRyhDXgFpEL8GwpsRe0IeIixNTe3
         DhCVlUrSjV4BwcVcOF6+FF3Zo9Rpo1tFOeS9mPYQTnGdaSGsgeefOsk2Jz
         dA+L10TeYt9BgDfQNZtKdN1WO//KgIqXP7OdEFE4LjFYNcUxZQ4FADY+8=
        From: Joe SixPack <joe@football.example.com>
        To: Suzie Q <suzie@shopping.example.net>
        Subject: Is dinner ready?
        Date: Fri, 11 Jul 2003 21:00:37 -0700 (PDT)
        Message-ID: <20030712040037.46341.5F8J@football.example.com>

        Hi.

        We lost the game.  Are you hungry yet?

        Joe.

        EMAIL;
    private const RFC_8463_KEYS = [
        'brisbane._domainkey.football.example.com' => 'v=DKIM1; k=ed25519; p=11qYAYKxCrfVS/7TyWQHOg7hcvPapiMlrwIaaPcHURo=',
        'test._domainkey.football.example.com' => 'v=DKIM1; k=rsa; p=MIGfMA0GCSqGSIb3DQEBAQUAA4GNADCBiQKBgQDkHlOQoBTzWR'
            . 'iGs5V6NpP3idY6Wk08a5qhdR6wy5bdOKb2jLQiY/J16JYi0Qvx/byYzCNb3W91y3FutAC'
            . 'DfzwQ/BC/e/8uBsCR+yz1Lxj+PL6lHvqMKrM3rG4hstT5QjvHO9PzoxZyVYLzBfO2EeC3'
            . 'Ip3G+2kryOTIKT+l/K4w3QIDAQAB',
    ];

    private static string $privateKey;
    private static string $publicKey;

    public static function setUpBeforeClass(): void
    {
        [self::$privateKey, self::$publicKey] = self::keyPair(2048);
    }

    #[RequiresPhpExtension('sodium')]
    public function testRfc8463Example(): void
    {
        $verifier = $this->verifier(self::RFC_8463_KEYS);
        foreach ([self::RFC_8463, str_replace("\n", "\r\n", self::RFC_8463)] as $email) {
            [$ed25519, $rsa] = $verifier->verify($email);

            $this->assertSame('', $ed25519->reason . $rsa->reason);
            $this->assertTrue($ed25519->isValid());
            $this->assertTrue($rsa->isValid());
            $this->assertSame(['football.example.com', 'test'], [$rsa->domain, $rsa->selector]);
            $this->assertSame(['from', 'to', 'subject', 'date', 'message-id'], $rsa->signedHeaders);
        }
    }

    /**
     * @return iterable<string, array{string, string, DkimStatus}>
     */
    public static function alterations(): iterable
    {
        yield 'corps' => ['lost', 'won', DkimStatus::Fail];
        yield 'sujet' => ['Is dinner', 'Is lunch', DkimStatus::Fail];
        yield 'From ajouté, scellé par la signature' => ["\nDate:", "\nFrom: x@y.z\nDate:", DkimStatus::Fail];
        yield 'To ajouté, non scellé' => ["\nTo: Suzie", "\nTo: x@y.z\nTo: Suzie", DkimStatus::Policy];
        yield 'header signé retiré' => ["To: Suzie Q <suzie@shopping.example.net>\n", '', DkimStatus::Fail];
        yield 'espaces, sans effet en relaxed' => ['Subject: Is dinner', "subject:\n  Is  dinner", DkimStatus::Pass];
        yield 'header non signé' => ["\nTo: Suzie", "\nX-Spam: no\nTo: Suzie", DkimStatus::Pass];
        yield 'signature' => ['b=F45d', 'b=F45e', DkimStatus::Fail];
        yield 'SHA-1' => ['a=rsa-sha256', 'a=rsa-sha1', DkimStatus::Policy];
        yield 'étiquette en double' => ['s=test;', 's=test; s=test;', DkimStatus::PermanentError];
        yield 'version' => ['v=1; a=rsa', 'v=2; a=rsa', DkimStatus::PermanentError];
        yield 'From non signé' => ['h=from : to : subject :', 'h=to : subject :', DkimStatus::Fail];
        yield 'identité étrangère' => ["i=@football.example.com;\n q=dns/txt; s=test", "i=@ball.example.com;\n q=dns/txt; s=test", DkimStatus::PermanentError];
        yield 'sélecteur inconnu' => ['s=test', 's=autre', DkimStatus::PermanentError];
    }

    #[DataProvider('alterations')]
    public function testAlterations(string $search, string $replacement, DkimStatus $expected): void
    {
        $email = str_replace($search, $replacement, self::RFC_8463);
        $this->assertNotSame(self::RFC_8463, $email);

        $this->assertSame($expected, $this->verifier(self::RFC_8463_KEYS)->verify($email)[1]->status);
    }

    /**
     * Forme "simple", qui garde les espaces d'origine. Signé par dkimpy : l'exemple de la RFC 6376
     * n'est pas vérifiable, sa mise en page ayant changé les espaces.
     */
    public function testSimpleCanonicalization(): void
    {
        $email = "DKIM-Signature: v=1; a=rsa-sha256; c=simple/simple;\r\n"
            . " d=football.example.com; i=@football.example.com; q=dns/txt; s=test;\r\n"
            . " t=1797212961; h=from : subject;\r\n"
            . " bh=KkooFWP7ThOGkp1kNikysYMe+0mkBS0FprQJQqPVMdg=;\r\n"
            . " b=s4dWiATExzhpb1mxj+SMR1wLh+JZC9v0GOFGpwK2ho7AO9ZO2RmbPAdkY8sjCPPQUFq4k\r\n"
            . " 5YkmcVaZXxgS+UrdjwN0WmZfZ94c6Gjo6tDhkbcQTY9CC/r79WqT8VsP4F4o8ls/lprrpT7\r\n"
            . " yegLlX1Hqf4ItjK5J8rIjxZl4MWd8OU=\r\n"
            . "From: a@football.example.com\r\n"
            . "Subject:  deux  espaces\r\n"
            . "\tet un repli\r\n"
            . "\r\n"
            . "Corps  avec  espaces \r\n"
            . "\r\n"
            . "\r\n";
        $verifier = $this->verifier(self::RFC_8463_KEYS);

        $this->assertTrue($verifier->verify($email)[0]->isValid());
        $this->assertTrue($verifier->verify($email . "\r\n")[0]->isValid());
        $this->assertFalse($verifier->verify(str_replace('avec  espaces', 'avec espaces', $email))[0]->isValid());
        $this->assertFalse($verifier->verify(str_replace('deux  espaces', 'deux espaces', $email))[0]->isValid());
    }

    public function testAmbiguousHeadersAreRefused(): void
    {
        $email = str_replace("\n", "\r\n", self::RFC_8463);
        foreach (["X: 1\nFrom: x@y.z", "X: 1\rFrom: x@y.z", 'sans deux-points', 'nom invalide: 1'] as $line) {
            $result = $this->verifier(self::RFC_8463_KEYS)->verify("{$line}\r\n{$email}")[1];
            $this->assertSame(DkimStatus::PermanentError, $result->status);
        }
    }

    public function testMboxEnvelopeLineIsIgnored(): void
    {
        $verifier = $this->verifier(self::RFC_8463_KEYS);
        $line = "From mboxrd@z Thu Jan  1 00:00:00 1970\n";

        $this->assertTrue($verifier->verify($line . self::RFC_8463)[1]->isValid());
        $this->assertSame(DkimStatus::PermanentError, $verifier->verify("X: 1\n" . $line . self::RFC_8463)[1]->status);
    }

    public function testOurSignature(): void
    {
        $result = $this->check("v=DKIM1; k=rsa; p=" . self::$publicKey);

        $this->assertTrue($result->isValid());
        $this->assertFalse($result->isTest);
    }

    /**
     * @return iterable<string, array{?string, DkimStatus}>
     */
    public static function keyRecords(): iterable
    {
        yield 'DNS muet' => [null, DkimStatus::TemporaryError];
        yield 'révoquée' => ['v=DKIM1; p=', DkimStatus::PermanentError];
        yield 'autre version' => ['v=DKIM2; p=%s', DkimStatus::PermanentError];
        yield 'autre texte' => ['v=spf1 -all', DkimStatus::PermanentError];
        yield 'autre type' => ['k=ed25519; p=%s', DkimStatus::PermanentError];
        yield 'SHA-1 seul' => ['h=sha1; p=%s', DkimStatus::PermanentError];
        yield 'autre service' => ['s=tlsrpt; p=%s', DkimStatus::PermanentError];
        yield 'illisible' => ['p=AAAA', DkimStatus::PermanentError];
        yield 'sans version' => ['p=%s', DkimStatus::Pass];
        yield 'email et étiquette inconnue' => ['s=email; h=sha1:sha256; n=note; t=s; p=%s', DkimStatus::Pass];
    }

    #[DataProvider('keyRecords')]
    public function testKeyRecords(?string $record, DkimStatus $expected): void
    {
        $result = $this->check($record === null ? null : str_replace('%s', self::$publicKey, $record));

        $this->assertSame($expected, $result->status, $result->reason);
    }

    public function testDomainInTestMode(): void
    {
        $this->assertTrue($this->check('t=y; p=' . self::$publicKey)->isTest);
        $this->assertTrue($this->check('t=y; k=ed25519; p=' . self::$publicKey)->isTest);
    }

    public function testPartlySignedBodyIsNotTrusted(): void
    {
        $email = $this->signedByHand('l=4; ', "abc\r\n", "abc\r\n");
        $this->assertSame(DkimStatus::Policy, $this->verifyByHand($email)->status);

        $email = $this->signedByHand('l=9; ', "abc\r\n", "abc\r\n");
        $this->assertSame(DkimStatus::Fail, $this->verifyByHand($email)->status);

        $email = $this->signedByHand('l=5; ', "abc\r\n", "abc\r\n");
        $this->assertTrue($this->verifyByHand($email)->isValid());
    }

    public function testExpiredSignature(): void
    {
        $email = $this->signedByHand('t=1000; x=2000; ', "abc\r\n", "abc\r\n");

        $this->assertTrue($this->verifyByHand($email, '@1500')->isValid());
        $this->assertSame(DkimStatus::PermanentError, $this->verifyByHand($email, '@2001')->status);
    }

    public function testUnsignedEmail(): void
    {
        $this->assertSame([], $this->verifier([])->verify("From: a@b.c\r\n\r\nDKIM-Signature: v=1\r\n"));
        $this->assertSame([], $this->verifier([])->verify(''));
    }

    public function testNumberOfSignaturesIsLimited(): void
    {
        $email = str_repeat("DKIM-Signature: v=1\r\n", 1000) . "From: a@b.c\r\n\r\n";

        $this->assertCount(10, $this->verifier([])->verify($email));
    }

    private function check(?string $record): DkimResult
    {
        $signed = (new DkimSigner('example.com', 'mail', self::$privateKey))->sign("From: a@example.com\r\n\r\nBonjour\r\n");

        return $this->verifier(['mail._domainkey.example.com' => $record])->verify($signed)[0];
    }

    /**
     * Signature avec des étiquettes que DkimSigner n'écrit pas.
     */
    private function signedByHand(string $tags, string $body, string $hashedBody): string
    {
        if (preg_match('/l=(\d+)/', $tags, $match)) {
            $hashedBody = substr($hashedBody, 0, (int) $match[1]);
        }
        $field = 'DKIM-Signature: v=1; a=rsa-sha256; d=example.com; s=mail; h=from; ' . $tags
            . 'bh=' . base64_encode(hash('sha256', $hashedBody, true)) . '; b=';
        self::assertTrue(openssl_sign("From: a@example.com\r\n{$field}", $signature, self::$privateKey, OPENSSL_ALGO_SHA256));
        self::assertIsString($signature);

        return $field . base64_encode($signature) . "\r\nFrom: a@example.com\r\n\r\n{$body}";
    }

    private function verifyByHand(string $email, string $now = 'now'): DkimResult
    {
        return $this->verifier(['mail._domainkey.example.com' => 'p=' . self::$publicKey])
            ->verify($email, new \DateTimeImmutable($now))[0];
    }

    /**
     * @param array<string, ?string> $records null pour un DNS qui ne répond pas
     */
    private function verifier(array $records): DkimVerifier
    {
        return new DkimVerifier(new class ($records) implements TxtRecordResolver {
            /**
             * @param array<string, ?string> $records
             */
            public function __construct(private readonly array $records)
            {
            }

            public function txtRecords(string $name): ?array
            {
                if (!\array_key_exists($name, $this->records)) {
                    return [];
                }

                return $this->records[$name] === null ? null : [$this->records[$name]];
            }
        });
    }

    /**
     * @param positive-int $bits
     * @return array{string, string} clé privée en PEM, clé publique telle que publiée dans le DNS
     */
    private static function keyPair(int $bits): array
    {
        $key = openssl_pkey_new(['private_key_bits' => $bits]);
        self::assertNotFalse($key);
        openssl_pkey_export($key, $privateKey);
        self::assertIsString($privateKey);
        $publicKey = openssl_pkey_get_details($key)['key'] ?? null;
        self::assertIsString($publicKey);

        return [$privateKey, preg_replace('/-----[^-]+-----|\s/', '', $publicKey) ?? ''];
    }
}
