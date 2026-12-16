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
 * Encrypts the content of a message as PGP/MIME. To sign as well, sign first.
 */
#[RFC([
    ['3156', 'MIME Security with OpenPGP (OpenPGP encrypted data, section 4)'],
])]
final class PgpEncrypter
{
    /** @var non-empty-list<string> */
    private readonly array $recipients;

    /**
     * The keyring's keys are taken on trust: put only verified keys in it.
     *
     * @param string $recipient fingerprint of a recipient's key
     * @param string ...$others other recipients; include the sender so they can read it back
     */
    public function __construct(private readonly GpgCommand $gpg, string $recipient, string ...$others)
    {
        $this->recipients = [$recipient, ...array_values($others)];
    }

    /**
     * The message headers stay readable, subject included.
     */
    public function encrypt(Message $message): Message
    {
        $arguments = ['--armor', '--trust-model', 'always', '--encrypt'];
        foreach ($this->recipients as $recipient) {
            array_push($arguments, '--recipient', $recipient);
        }

        $result = $this->gpg->run($arguments, (new MessageWriter())->writePart($message->content()));
        if (!$result->isEncrypted()) {
            throw new SecurityException('PGP encryption failed: key missing, expired or revoked?');
        }

        return $message->withReplacedContent(new Part(
            new HeaderBag([new Header('Content-Type', 'multipart/encrypted; protocol="application/pgp-encrypted"')]),
            Body::fromString(''),
            [
                new Part(
                    new HeaderBag([new Header('Content-Type', 'application/pgp-encrypted')]),
                    Body::fromString("Version: 1\r\n"),
                ),
                new Part(
                    new HeaderBag([
                        new Header('Content-Type', 'application/octet-stream; name=encrypted.asc'),
                        new Header('Content-Disposition', 'inline; filename=encrypted.asc'),
                    ]),
                    Body::fromString($result->armoredOutput()),
                ),
            ],
        ));
    }
}
