<?php

declare(strict_types=1);

namespace UniversalMime\Tests\Security;

use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use UniversalMime\Email\AttachedFile;
use UniversalMime\Email\Email;
use UniversalMime\Exception\SecurityException;
use UniversalMime\Exception\WriteException;
use UniversalMime\Model\Message;
use UniversalMime\Security\SmimeEncrypter;
use UniversalMime\Security\SmimeReader;
use UniversalMime\Security\SmimeSigner;
use UniversalMime\Security\TemporaryFile;
use UniversalMime\UniversalMime;

#[RequiresPhpExtension('openssl')]
final class SmimeReaderTest extends TestCase
{
    private const ENTITY = "Content-Type: text/plain; charset=utf-8\r\nContent-Transfer-Encoding: 8bit\r\n\r\nÉté =20\r\n";

    private static string $authority;
    private static string $certificate;
    private static string $privateKey;

    public static function setUpBeforeClass(): void
    {
        [self::$authority, $authorityKey] = self::certificate('Authority', null, null);
        [self::$certificate, self::$privateKey] = self::certificate('Alice', self::$authority, $authorityKey);
    }

    public function testDecrypt(): void
    {
        $opened = (new SmimeReader())->decrypt($this->encrypted(self::ENTITY), self::$certificate, self::$privateKey);

        $this->assertSame("Été =20\r\n", $opened->content->textContents());
        $this->assertSame([], $opened->signers);
    }

    public function testDecryptWithAnotherKeyFails(): void
    {
        [$certificate, $key] = self::certificate('Bob', null, null);

        $this->expectException(SecurityException::class);
        (new SmimeReader())->decrypt($this->encrypted(self::ENTITY), $certificate, $key);
    }

    public function testVerifyDetachedSignature(): void
    {
        $trusted = new TemporaryFile(self::$authority);
        $opened = (new SmimeReader())->verify($this->signed(true), [$trusted->path]);

        $this->assertSame("Été =20\r\n", $opened->content->textContents());
        $this->assertCount(1, $opened->signers);
        $this->assertTrue(openssl_x509_check_private_key($opened->signers[0], self::$privateKey));
    }

    public function testVerifySurvivesRewriteAndUnixLineEndings(): void
    {
        $trusted = new TemporaryFile(self::$authority);
        $signed = $this->signed(true);
        $rewritten = UniversalMime::write($signed);

        foreach ([$rewritten, str_replace("\r\n", "\n", $rewritten)] as $raw) {
            $opened = (new SmimeReader())->verify(UniversalMime::parse($raw), [$trusted->path]);
            $this->assertStringContainsString('Été', $opened->content->textContents());
        }
    }

    public function testSignedThenEncrypted(): void
    {
        $trusted = new TemporaryFile(self::$authority);
        $reader = new SmimeReader();
        $message = $this->encrypted(UniversalMime::write($this->signed(false)));

        $decrypted = $reader->decrypt($message, self::$certificate, self::$privateKey)->content;
        $opened = $reader->verify($decrypted, [$trusted->path]);

        $this->assertSame("Été =20\r\n", $opened->content->textContents());
        $this->assertCount(1, $opened->signers);
    }

    public function testAlteredContentIsRefused(): void
    {
        $trusted = new TemporaryFile(self::$authority);
        $raw = str_replace('Été', 'Eté', UniversalMime::write($this->signed(true)));

        $this->expectException(SecurityException::class);
        (new SmimeReader())->verify(UniversalMime::parse($raw), [$trusted->path]);
    }

    public function testUnknownAuthorityIsRefused(): void
    {
        [$other] = self::certificate('Autre', null, null);
        $trusted = new TemporaryFile($other);

        $this->expectException(SecurityException::class);
        (new SmimeReader())->verify($this->signed(true), [$trusted->path]);
    }

    public function testUnsignedContentIsRefused(): void
    {
        $this->expectException(SecurityException::class);
        (new SmimeReader())->verify(UniversalMime::parse(self::ENTITY));
    }

    public function testSignAndEncryptWithOurWriters(): void
    {
        $trusted = new TemporaryFile(self::$authority);
        $email = (new Email())->from('a@example.com')->to('b@example.com')->subject('Sujet')
            ->text("Été \nfin ")->attach(new AttachedFile("Subject: x \r\n\r\nx", 'a.eml'))->toMessage();

        $signed = (new SmimeSigner(self::$certificate, self::$privateKey))->sign($email);
        $this->assertSame('sha-256', $signed->contentType()->getParam('micalg')?->value);
        $encrypted = UniversalMime::parse(UniversalMime::write((new SmimeEncrypter(self::$certificate))->encrypt($signed)));
        $this->assertSame('Sujet', $encrypted->headers->get('Subject')?->value);

        $reader = new SmimeReader();
        $decrypted = $reader->decrypt($encrypted, self::$certificate, self::$privateKey)->content;
        $opened = $reader->verify($decrypted, [$trusted->path]);
        $this->assertSame("Été \r\nfin ", $opened->content->children[0]->textContents());
        $this->assertCount(1, $opened->signers);
    }

    public function testEightBitContentIsEncodedBeforeSigning(): void
    {
        $signer = new SmimeSigner(self::$certificate, self::$privateKey);
        $raw = UniversalMime::write($signer->sign(UniversalMime::parse(self::ENTITY)));

        $this->assertDoesNotMatchRegularExpression('/[\x80-\xFF]/', $raw);
        $trusted = new TemporaryFile(self::$authority);
        $opened = (new SmimeReader())->verify(UniversalMime::parse($raw), [$trusted->path]);
        $this->assertSame("Été =20\r\n", $opened->content->textContents());

        $forwarded = UniversalMime::parse("Content-Type: message/rfc822\r\n\r\nSubject: x\r\n\r\nÉté");
        $this->expectException(WriteException::class);
        $signer->sign($forwarded);
    }

    public function testKeyOfAnotherCertificateIsRefused(): void
    {
        [, $otherKey] = self::certificate('Bob', null, null);

        $this->expectException(SecurityException::class);
        new SmimeSigner(self::$certificate, $otherKey);
    }

    private function encrypted(string $entity): Message
    {
        $in = new TemporaryFile($entity);
        $out = new TemporaryFile();
        $this->assertTrue(openssl_cms_encrypt(
            $in->path,
            $out->path,
            self::$certificate,
            [],
            OPENSSL_CMS_BINARY,
            OPENSSL_ENCODING_SMIME,
            OPENSSL_CIPHER_AES_256_CBC,
        ));

        return UniversalMime::parse($out->contents());
    }

    private function signed(bool $isDetached): Message
    {
        $in = new TemporaryFile(self::ENTITY);
        $out = new TemporaryFile();
        $this->assertTrue(openssl_pkcs7_sign(
            $in->path,
            $out->path,
            self::$certificate,
            self::$privateKey,
            [],
            PKCS7_BINARY | ($isDetached ? PKCS7_DETACHED : 0),
        ));

        return UniversalMime::parse($out->contents());
    }

    /**
     * @return array{string, string} certificate and private key, in PEM
     */
    private static function certificate(string $name, ?string $issuer, ?string $issuerKey): array
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048]);
        self::assertNotFalse($key);
        openssl_pkey_export($key, $privateKey);
        self::assertIsString($privateKey);
        $request = openssl_csr_new(['commonName' => $name], $key);
        self::assertInstanceOf(\OpenSSLCertificateSigningRequest::class, $request);

        $signed = openssl_csr_sign($request, $issuer, $issuerKey ?? $privateKey, 2, null, random_int(1, 1 << 30));
        self::assertNotFalse($signed);
        openssl_x509_export($signed, $certificate);
        self::assertIsString($certificate);

        return [$certificate, $privateKey];
    }
}
