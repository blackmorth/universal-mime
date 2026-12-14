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
use UniversalMime\Writer\MessageWriter;

/**
 * Chiffre le contenu d'un message en PGP/MIME. Pour signer aussi, signer d'abord.
 */
#[RFC([
    ['3156', 'MIME Security with OpenPGP (OpenPGP encrypted data, section 4)'],
])]
final class PgpEncrypter
{
    /** @var non-empty-list<string> */
    private readonly array $recipients;

    /**
     * Les clés du trousseau sont crues sur parole : n'y mettre que des clés vérifiées.
     *
     * @param string $recipient empreinte de la clé d'un destinataire
     * @param string ...$others autres destinataires ; y mettre l'expéditeur pour qu'il puisse se relire
     */
    public function __construct(private readonly GpgCommand $gpg, string $recipient, string ...$others)
    {
        $this->recipients = [$recipient, ...array_values($others)];
    }

    /**
     * Les headers du message restent lisibles, sujet compris.
     */
    public function encrypt(Message $message): Message
    {
        $arguments = ['--armor', '--trust-model', 'always', '--encrypt'];
        foreach ($this->recipients as $recipient) {
            array_push($arguments, '--recipient', $recipient);
        }

        $result = $this->gpg->run($arguments, (new MessageWriter())->writePart($message->content()));
        if (!$result->isEncrypted()) {
            throw new SecurityException('Chiffrement PGP impossible : clé absente, expirée ou révoquée ?');
        }

        return $message->withReplacedContent(new Part(
            new HeaderBag([new Header('Content-Type', 'multipart/encrypted; protocol="application/pgp-encrypted"')]),
            Body::fromString(''),
            [
                new Part(
                    new HeaderBag([new Header('Content-Type', 'application/pgp-encrypted')]),
                    Body::fromString("Version: 1\r\n")
                ),
                new Part(
                    new HeaderBag([
                        new Header('Content-Type', 'application/octet-stream; name=encrypted.asc'),
                        new Header('Content-Disposition', 'inline; filename=encrypted.asc'),
                    ]),
                    Body::fromString($result->armoredOutput())
                ),
            ]
        ));
    }
}
