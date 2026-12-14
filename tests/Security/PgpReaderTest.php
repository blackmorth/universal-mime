<?php

declare(strict_types=1);

namespace UniversalMime\Tests\Security;

use PHPUnit\Framework\TestCase;
use UniversalMime\Exception\SecurityException;
use UniversalMime\Model\Message;
use UniversalMime\Security\GpgCommand;
use UniversalMime\Security\PgpReader;
use UniversalMime\Security\TemporaryFile;
use UniversalMime\UniversalMime;

final class PgpReaderTest extends TestCase
{
    private const ENTITY = "Content-Type: text/plain; charset=utf-8\r\nContent-Transfer-Encoding: 8bit\r\n\r\nÉté";
    private const PASSPHRASE = 'mot de passe';

    private string $home;
    private GpgCommand $gpg;

    protected function setUp(): void
    {
        exec('gpg --version 2>/dev/null', $output, $exitCode);
        if ($exitCode !== 0) {
            $this->markTestSkipped('gpg absent.');
        }

        // Chemin court : celui de la socket de gpg-agent est limité à une centaine d'octets.
        $this->home = '/tmp/um' . bin2hex(random_bytes(4));
        mkdir($this->home, 0700);
        $this->gpg = new GpgCommand($this->home);
        $this->gpg->run(['--quick-gen-key', 'alice@example.com', 'future-default', 'default', 'never'], '', self::PASSPHRASE);
    }

    protected function tearDown(): void
    {
        if (isset($this->home)) {
            exec('gpgconf --homedir ' . escapeshellarg($this->home) . ' --kill gpg-agent 2>/dev/null');
            exec('rm -rf ' . escapeshellarg($this->home));
        }
    }

    public function testDecryptSignedContent(): void
    {
        $message = $this->encrypted('--sign', '--encrypt');
        $opened = (new PgpReader($this->gpg))->decrypt($message, self::PASSPHRASE);

        $this->assertSame('Été', $opened->content->textContents());
        $this->assertCount(1, $opened->signers);
        $this->assertMatchesRegularExpression('/^[0-9A-F]{40}$/', $opened->signers[0]);
    }

    public function testDecryptUnsignedContent(): void
    {
        $this->assertSame([], (new PgpReader($this->gpg))->decrypt($this->encrypted('--encrypt'), self::PASSPHRASE)->signers);
    }

    public function testWrongPassphraseIsRefused(): void
    {
        $message = $this->encrypted('--encrypt');
        exec('gpgconf --homedir ' . escapeshellarg($this->home) . ' --kill gpg-agent');

        $this->expectException(SecurityException::class);
        (new PgpReader($this->gpg))->decrypt($message, 'faux');
    }

    public function testSignedButNotEncryptedPayloadIsRefused(): void
    {
        $this->expectException(SecurityException::class);
        (new PgpReader($this->gpg))->decrypt($this->encrypted('--sign'), self::PASSPHRASE);
    }

    public function testVerifyDetachedSignature(): void
    {
        $opened = (new PgpReader($this->gpg))->verify(UniversalMime::parse(UniversalMime::write($this->signed(self::ENTITY))));

        $this->assertSame('Été', $opened->content->textContents());
        $this->assertCount(1, $opened->signers);
    }

    public function testAlteredContentIsRefused(): void
    {
        $raw = str_replace('Été', 'Eté', UniversalMime::write($this->signed(self::ENTITY)));

        $this->expectException(SecurityException::class);
        (new PgpReader($this->gpg))->verify(UniversalMime::parse($raw));
    }

    public function testRevokedKeyIsRefused(): void
    {
        $message = $this->signed(self::ENTITY);
        $certificates = glob($this->home . '/openpgp-revocs.d/*.rev');
        self::assertIsArray($certificates);
        $revocation = str_replace(':-----BEGIN', '-----BEGIN', (string) file_get_contents($certificates[0]));
        $file = new TemporaryFile($revocation);
        $this->gpg->run(['--import', $file->path], '');

        $this->expectException(SecurityException::class);
        (new PgpReader($this->gpg))->verify($message);
    }

    private function encrypted(string ...$actions): Message
    {
        $encrypted = $this->gpg->run(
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

    private function signed(string $entity): Message
    {
        $signature = $this->gpg->run(['--detach-sign', '--armor'], $entity, self::PASSPHRASE)->output;
        $this->assertStringContainsString('BEGIN PGP SIGNATURE', $signature);

        return UniversalMime::parse(
            "Content-Type: multipart/signed; protocol=\"application/pgp-signature\"; boundary=b\r\n\r\n"
            . "--b\r\n{$entity}\r\n--b\r\nContent-Type: application/pgp-signature\r\n\r\n{$signature}\r\n--b--\r\n"
        );
    }
}
