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
 * Encrypts the content of a message as S/MIME. To sign as well, sign first.
 */
#[RFC([
    ['8551', 'S/MIME Version 4.0 Message Specification (section 3.3)'],
])]
final class SmimeEncrypter
{
    /** @var non-empty-list<string> */
    private readonly array $recipients;

    /**
     * @param string $recipient a recipient's certificate, in PEM
     * @param string ...$others other recipients; include the sender so they can read it back
     */
    public function __construct(string $recipient, string ...$others)
    {
        if (!\extension_loaded('openssl')) {
            throw new SecurityException('S/MIME demande l\'extension openssl.');
        }
        $this->recipients = [$recipient, ...array_values($others)];
    }

    /**
     * The message headers stay readable, subject included.
     */
    public function encrypt(Message $message): Message
    {
        $input = new TemporaryFile((new MessageWriter())->writePart($message->content()));
        $output = new TemporaryFile();

        // AES-256-CBC: what all current software can read; GCM is still not widespread.
        $isEncrypted = @openssl_cms_encrypt(
            $input->path,
            $output->path,
            $this->recipients,
            [],
            OPENSSL_CMS_BINARY,
            OPENSSL_ENCODING_DER,
            OPENSSL_CIPHER_AES_256_CBC,
        );
        if (!$isEncrypted) {
            throw OpensslFailure::because('Chiffrement S/MIME impossible');
        }

        return $message->withReplacedContent(new Part(
            new HeaderBag([
                new Header('Content-Type', 'application/pkcs7-mime; smime-type=enveloped-data; name=smime.p7m'),
                new Header('Content-Disposition', 'attachment; filename=smime.p7m'),
                new Header('Content-Transfer-Encoding', 'base64'),
            ]),
            Body::fromString($output->contents()),
        ));
    }
}
