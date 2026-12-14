<?php

declare(strict_types=1);

namespace UniversalMime\Tests\Security;

use PHPUnit\Framework\TestCase;
use UniversalMime\Exception\SecurityException;
use UniversalMime\Model\Message;
use UniversalMime\Security\GpgCommand;
use UniversalMime\Security\PgpEncrypter;
use UniversalMime\Security\PgpReader;
use UniversalMime\Security\PgpSigner;
use UniversalMime\Security\TemporaryFile;
use UniversalMime\UniversalMime;

final class PgpReaderTest extends TestCase
{
    private const ENTITY = "Content-Type: text/plain; charset=utf-8\r\nContent-Transfer-Encoding: 8bit\r\n\r\nÉté";
    private const PASSPHRASE = 'mot de passe';

    private static string $home;
    private static GpgCommand $gpg;

    /**
     * Un seul trousseau pour la classe : créer une clé prend plusieurs secondes.
     */
    public static function setUpBeforeClass(): void
    {
        exec('gpg --version 2>/dev/null', $output, $exitCode);
        if ($exitCode !== 0) {
            self::markTestSkipped('gpg absent.');
        }

        // Chemin court : celui de la socket de gpg-agent est limité à une centaine d'octets.
        self::$home = '/tmp/um' . bin2hex(random_bytes(4));
        mkdir(self::$home, 0700);
        self::$gpg = new GpgCommand(self::$home);
        self::createKey('alice@example.com');
    }

    public static function tearDownAfterClass(): void
    {
        if (isset(self::$home)) {
            exec('gpgconf --homedir ' . escapeshellarg(self::$home) . ' --kill gpg-agent 2>/dev/null');
            exec('rm -rf ' . escapeshellarg(self::$home));
        }
    }

    public function testDecryptSignedContent(): void
    {
        $message = $this->encrypted('--sign', '--encrypt');
        $opened = (new PgpReader(self::$gpg))->decrypt($message, self::PASSPHRASE);

        $this->assertSame('Été', $opened->content->textContents());
        $this->assertCount(1, $opened->signers);
        $this->assertMatchesRegularExpression('/^[0-9A-F]{40}$/', $opened->signers[0]);
    }

    public function testDecryptUnsignedContent(): void
    {
        $this->assertSame([], (new PgpReader(self::$gpg))->decrypt($this->encrypted('--encrypt'), self::PASSPHRASE)->signers);
    }

    public function testWrongPassphraseIsRefused(): void
    {
        $message = $this->encrypted('--encrypt');
        exec('gpgconf --homedir ' . escapeshellarg(self::$home) . ' --kill gpg-agent');

        $this->expectException(SecurityException::class);
        (new PgpReader(self::$gpg))->decrypt($message, 'faux');
    }

    public function testSignedButNotEncryptedPayloadIsRefused(): void
    {
        $this->expectException(SecurityException::class);
        (new PgpReader(self::$gpg))->decrypt($this->encrypted('--sign'), self::PASSPHRASE);
    }

    public function testVerifyDetachedSignature(): void
    {
        $opened = (new PgpReader(self::$gpg))->verify(UniversalMime::parse(UniversalMime::write($this->signed(self::ENTITY))));

        $this->assertSame('Été', $opened->content->textContents());
        $this->assertCount(1, $opened->signers);
    }

    public function testAlteredContentIsRefused(): void
    {
        $raw = str_replace('Été', 'Eté', UniversalMime::write($this->signed(self::ENTITY)));

        $this->expectException(SecurityException::class);
        (new PgpReader(self::$gpg))->verify(UniversalMime::parse($raw));
    }

    public function testRevokedKeyIsRefused(): void
    {
        $known = $this->revocationCertificates();
        self::createKey('eve@example.com');
        $certificates = array_values(array_diff($this->revocationCertificates(), $known));
        $message = $this->signed(self::ENTITY, 'eve@example.com');
        $this->assertCount(1, (new PgpReader(self::$gpg))->verify($message)->signers);

        $revocation = str_replace(':-----BEGIN', '-----BEGIN', (string) file_get_contents($certificates[0]));
        $file = new TemporaryFile($revocation);
        self::$gpg->run(['--import', $file->path], '');

        $this->expectException(SecurityException::class);
        (new PgpReader(self::$gpg))->verify($message);
    }

    public function testSignAndEncryptWithOurWriters(): void
    {
        $message = UniversalMime::parse("Subject: Sujet\r\n" . self::ENTITY);
        $signed = (new PgpSigner(self::$gpg, 'alice@example.com', self::PASSPHRASE))->sign($message);
        $this->assertStringStartsWith('pgp-sha', $signed->contentType()->getParam('micalg')->value ?? '');

        $encrypted = UniversalMime::parse(UniversalMime::write(
            (new PgpEncrypter(self::$gpg, 'alice@example.com'))->encrypt($signed)
        ));
        $this->assertSame('Sujet', $encrypted->headers->get('Subject')?->value);

        $reader = new PgpReader(self::$gpg);
        $opened = $reader->verify($reader->decrypt($encrypted, self::PASSPHRASE)->content);
        $this->assertSame('Été', $opened->content->textContents());
        $this->assertCount(1, $opened->signers);
    }

    public function testUnknownRecipientIsRefused(): void
    {
        $this->expectException(SecurityException::class);
        (new PgpEncrypter(self::$gpg, 'alice@example.com', 'inconnu@example.com'))->encrypt(UniversalMime::parse(self::ENTITY));
    }

    public function testUnknownSignerIsRefused(): void
    {
        $this->expectException(SecurityException::class);
        (new PgpSigner(self::$gpg, 'inconnu@example.com'))->sign(UniversalMime::parse(self::ENTITY));
    }

    private function encrypted(string ...$actions): Message
    {
        $encrypted = self::$gpg->run(
            [...array_values($actions), '--armor', '--trust-model', 'always', '--recipient', 'alice@example.com'],
            self::ENTITY,
            self::PASSPHRASE
        )->output;
        $this->assertStringContainsString('BEGIN PGP MESSAGE', $encrypted);

        return UniversalMime::parse(
            "Content-Type: multipart/encrypted; protocol=\"application/pgp-encrypted\"; boundary=b\r\n\r\n"
            . "--b\r\nContent-Type: application/pgp-encrypted\r\n\r\nVersion: 1\r\n"
            . "--b\r\nContent-Type: application/octet-stream\r\n\r\n{$encrypted}\r\n--b--\r\n"
        );
    }

    private function signed(string $entity, string $signer = 'alice@example.com'): Message
    {
        $signature = self::$gpg->run(['--local-user', $signer, '--detach-sign', '--armor'], $entity, self::PASSPHRASE)->output;
        $this->assertStringContainsString('BEGIN PGP SIGNATURE', $signature);

        return UniversalMime::parse(
            "Content-Type: multipart/signed; protocol=\"application/pgp-signature\"; boundary=b\r\n\r\n"
            . "--b\r\n{$entity}\r\n--b\r\nContent-Type: application/pgp-signature\r\n\r\n{$signature}\r\n--b--\r\n"
        );
    }

    /**
     * @return string[]
     */
    private function revocationCertificates(): array
    {
        return glob(self::$home . '/openpgp-revocs.d/*.rev') ?: [];
    }

    private static function createKey(string $address): void
    {
        self::$gpg->run(['--quick-gen-key', $address, 'future-default', 'default', 'never'], '', self::PASSPHRASE);
    }
}
