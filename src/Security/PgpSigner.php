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
    /** Numéros OpenPGP (RFC 9580 §9.5) des algorithmes de hachage encore sûrs. */
    private const DIGEST_NAMES = [8 => 'pgp-sha256', 9 => 'pgp-sha384', 10 => 'pgp-sha512', 11 => 'pgp-sha224'];

    /**
     * @param string $key empreinte de la clé ; une adresse pourrait en désigner plusieurs
     */
    public function __construct(
        private readonly GpgCommand $gpg,
        private readonly string $key,
        #[\SensitiveParameter]
        private readonly string $passphrase = '',
    ) {
    }

    /**
     * Les headers du message (Subject, From…) ne sont pas couverts par la signature.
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
            throw new SecurityException('Signature PGP impossible, ou algorithme de hachage trop faible.');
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
