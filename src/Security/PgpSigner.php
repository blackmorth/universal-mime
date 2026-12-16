<?php

declare(strict_types=1);

namespace UniversalMime\Security;

use UniversalMime\Attributes\RFC;
use UniversalMime\Exception\SecurityException;
use UniversalMime\Model\Body;
use UniversalMime\Model\Header;
use UniversalMime\Model\HeaderBag;
use UniversalMime\Model\Message;
use UniversalMime\Model\Part;

#[RFC([
    ['3156', 'MIME Security with OpenPGP (OpenPGP signed data, section 5)'],
])]
final class PgpSigner
{
    /** OpenPGP numbers (RFC 9580 §9.5) of the hash algorithms still considered safe. */
    private const DIGEST_NAMES = [8 => 'pgp-sha256', 9 => 'pgp-sha384', 10 => 'pgp-sha512', 11 => 'pgp-sha224'];

    /**
     * @param string $key key fingerprint; an address could designate several
     */
    public function __construct(
        private readonly GpgCommand $gpg,
        private readonly string $key,
        #[\SensitiveParameter]
        private readonly string $passphrase = '',
    ) {
    }

    /**
     * The message headers (Subject, From…) are not covered by the signature.
     */
    public function sign(Message $message): Message
    {
        $content = new SignableContent($message);
        $result = $this->gpg->run(
            ['--local-user', $this->key, '--armor', '--detach-sign'],
            $content->bytes,
            $this->passphrase
        );

        $digestName = self::DIGEST_NAMES[$result->signatureHashAlgorithm() ?? 0] ?? null;
        if ($digestName === null) {
            throw new SecurityException('PGP signing failed, or hash algorithm too weak.');
        }

        return $content->signedBy(new Part(
            new HeaderBag([
                new Header('Content-Type', 'application/pgp-signature; name=signature.asc'),
                new Header('Content-Disposition', 'attachment; filename=signature.asc'),
            ]),
            Body::fromString($result->armoredOutput())
        ), $digestName);
    }
}
