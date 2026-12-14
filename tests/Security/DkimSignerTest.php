<?php

declare(strict_types=1);

namespace UniversalMime\Tests\Security;

use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use UniversalMime\Exception\SecurityException;
use UniversalMime\Exception\WriteException;
use UniversalMime\Security\DkimSigner;

#[RequiresPhpExtension('openssl')]
final class DkimSignerTest extends TestCase
{
    /** Message et clé de la RFC 8463, annexe A. */
    private const EMAIL = "From: Joe SixPack <joe@football.example.com>\r\n"
        . "To: Suzie Q <suzie@shopping.example.net>\r\n"
        . "Subject: Is dinner ready?\r\n"
        . "Date: Fri, 11 Jul 2003 21:00:37 -0700 (PDT)\r\n"
        . "Message-ID: <20030712040037.46341.5F8J@football.example.com>\r\n"
        . "\r\n"
        . "Hi.\r\n\r\nWe lost the game.  Are you hungry yet?\r\n\r\nJoe.\r\n";
    private const ED25519_KEY = "-----BEGIN PRIVATE KEY-----\n"
        . "MC4CAQAwBQYDK2VwBCIEIJ1hsZ3v/VpguoRK9JLsLMREScVpezJpGXA7rAMcrn9g\n"
        . "-----END PRIVATE KEY-----\n";

    /**
     * Le "bh" est celui de la RFC. Le "b" diffère, car nous signons d'autres headers : il a
     * été vérifié avec dkimpy.
     */
    #[RequiresPhpExtension('sodium')]
    public function testEd25519(): void
    {
        $signed = (new DkimSigner('football.example.com', 'brisbane', self::ED25519_KEY))
            ->sign(self::EMAIL, new \DateTimeImmutable('@1528637909'));

        $this->assertSame(
            "DKIM-Signature: v=1; a=ed25519-sha256; c=relaxed/relaxed;\r\n"
            . " d=football.example.com; s=brisbane;\r\n"
            . " t=1528637909;\r\n"
            . " h=from : from : reply-to : subject : subject : date : date : message-id\r\n"
            . " : to : to : cc : content-type;\r\n"
            . " bh=2jUSOH9NhtVGCQWNr9BrIAPreKQjO6Sn7XIkfJVOzv8=;\r\n"
            . " b=eYG2HMBDS9pu/NQlOhdLOOY/TcTrvV8X0E/YJ8V7ZbodJLPUPbiRtuaMx1RTgjmbHgRkdR\r\n"
            . " jB9uchnBdfCcJGDQ==\r\n"
            . self::EMAIL,
            $signed
        );
    }

    public function testRsa(): void
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048]);
        self::assertNotFalse($key);
        openssl_pkey_export($key, $pem, 'secret');
        self::assertIsString($pem);

        $signed = (new DkimSigner('example.com', 'mail', $pem, 'secret'))->sign(self::EMAIL);

        [$field] = explode("\r\nFrom:", $signed);
        $end = (int) strpos($field, ' b=') + \strlen(' b=');
        $unsigned = substr($field, 0, $end);
        $text = "from:Joe SixPack <joe@football.example.com>\r\n"
            . "subject:Is dinner ready?\r\n"
            . "date:Fri, 11 Jul 2003 21:00:37 -0700 (PDT)\r\n"
            . "message-id:<20030712040037.46341.5F8J@football.example.com>\r\n"
            . "to:Suzie Q <suzie@shopping.example.net>\r\n"
            . 'dkim-signature:' . str_replace("\r\n", '', substr($unsigned, \strlen('DKIM-Signature: ')));
        $signature = (string) base64_decode(substr($field, $end));
        $publicKey = openssl_pkey_get_details($key)['key'] ?? null;
        self::assertIsString($publicKey);
        $this->assertSame(1, openssl_verify($text, $signature, $publicKey, OPENSSL_ALGO_SHA256));
    }

    /**
     * RFC 6376 §3.4.5 : espaces réduits, lignes vides finales ignorées.
     */
    public function testCanonicalization(): void
    {
        $hash = base64_encode(hash('sha256', " C\r\nD E\r\n", true));
        foreach (["From: a@b.c\r\n\r\n C \r\nD \t E\r\n\r\n\r\n", "From: a@b.c\r\n\r\n C\r\nD E"] as $email) {
            $this->assertStringContainsString("bh={$hash};", $this->rsaSigner()->sign($email));
        }

        $empty = base64_encode(hash('sha256', '', true));
        $this->assertStringContainsString("bh={$empty};", $this->rsaSigner()->sign("From: a@b.c\r\n\r\n\r\n"));
    }

    public function testUnixLineEndingsAreRefused(): void
    {
        $this->expectException(WriteException::class);
        $this->rsaSigner()->sign("From: a@b.c\n\nx");
    }

    public function testMissingFromIsRefused(): void
    {
        $this->expectException(WriteException::class);
        $this->rsaSigner()->sign("Subject: x\r\n\r\nFrom: a@b.c\r\n");
    }

    public function testInjectionInDomainIsRefused(): void
    {
        $this->expectException(SecurityException::class);
        new DkimSigner('example.com; l=0', 'mail', '');
    }

    public function testWrongKeyIsRefused(): void
    {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        self::assertNotFalse($key);
        openssl_pkey_export($key, $pem);
        self::assertIsString($pem);

        $this->expectException(SecurityException::class);
        new DkimSigner('example.com', 'mail', $pem);
    }

    private function rsaSigner(): DkimSigner
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048]);
        self::assertNotFalse($key);
        openssl_pkey_export($key, $pem);
        self::assertIsString($pem);

        return new DkimSigner('example.com', 'mail', $pem);
    }
}
