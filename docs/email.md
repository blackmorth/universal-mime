# Emails

Complements to the Email section of the [README](../README.md).

## Composing an email

```php
use UniversalMime\Email\{AttachedFile, Email};

$email = (new Email())
    ->from('"Dupont, Élodie" <elodie@example.com>')
    ->to('bob@example.com', 'Team <team@example.com>')
    ->bcc('archive@example.com')               // never written into the message
    ->subject('Meeting moved')
    ->text('Hello')
    ->html('<p>Hello</p><img src="cid:logo.png">')
    ->embed(AttachedFile::fromPath('/images/logo.png'))
    ->attach(AttachedFile::fromPath('/reports/12.pdf', 'summary.pdf'))
    ->header('Auto-Submitted', 'auto-generated');

$raw = UniversalMime::write($email->toMessage()); // Date and Message-ID added

// For SMTP sending, which the library does not do:
$email->envelopeSender()->toWire();               // MAIL FROM
foreach ($email->recipients() as $recipient) {    // RCPT TO, blind copies included
    $recipient->toWire();
}
```

`priority(Priority::High)` writes `X-Priority` and `Importance` (RFC 2156). `returnPath('bounces@example.com')`
changes the bounce address announced to the server (`envelopeSender()`), without writing a header:
`Return-Path` is added at final delivery (RFC 5321 §4.4).

`answering($message)` files the email in the conversation of the received message. `Email` is immutable: keep
the value returned by each method.

The addresses of a received message are read with `AddressList::parse($headers->get('To')->value)->addresses()`.

## Large attachments

`StreamedFile` reads the file from disk only when writing, and `writeChunks()` returns the message
piece by piece, base64-encoded in blocks: the file is never loaded whole.

```php
use UniversalMime\Email\StreamedFile;

$email = $email->attach(new StreamedFile('/exports/archive.zip'));
$socket = fopen('php://output', 'w');
foreach (UniversalMime::writeChunks($email->toMessage()) as $chunk) {
    fwrite($socket, $chunk);
}
```

For a 200 MB attachment: 0.09 s and 4 MB of memory, against 0.55 s and 717 MB with `AttachedFile` and
`write()`. A SIP or HTTP message, which announces its length before the body, comes out in one piece. Signing
(DKIM, S/MIME, PGP) needs the whole message: `write()` then loads it into memory.

## Flowed text (format=flowed)

`->text($text, flowed: true)` cuts long paragraphs into short lines for transport (RFC 3676); the reader
joins them back. When reading, `$message->readableText()` returns the joined paragraphs, quotes included,
and behaves like `textContents()` for ordinary text.

## Signing and encrypting an email

```php
use UniversalMime\Security\{DkimSigner, GpgCommand, PgpEncrypter, PgpSigner, SmimeEncrypter, SmimeSigner};

$message = $email->toMessage();

// S/MIME: sign, then encrypt
$message = (new SmimeSigner($certificatePem, $privateKeyPem, $passphrase))->sign($message);
$message = (new SmimeEncrypter($recipientCertificatePem))->encrypt($message);

// or PGP/MIME
$gpg = new GpgCommand('/path/to/keyring');
$message = (new PgpSigner($gpg, $fingerprint, $passphrase))->sign($message);
$message = (new PgpEncrypter($gpg, $recipientFingerprint))->encrypt($message);

// DKIM last, on the final text
$raw = (new DkimSigner('example.com', 'selector', $dkimPrivateKeyPem))->sign(UniversalMime::write($message));
```

S/MIME and PGP protect only the content: `Subject`, `From` and `To` stay readable and unsigned.

## Verifying the DKIM signature of a received email

```php
use UniversalMime\Security\DkimVerifier;

foreach ((new DkimVerifier())->verify($raw) as $result) { // one result per signature, empty if unsigned
    $result->isValid();
    $result->status;         // Pass, Fail, Policy, TemporaryError (silent DNS: retry), PermanentError
    $result->reason;         // "The body was modified."
    $result->domain;         // domain that signed
    $result->signedHeaders;  // the other headers may have been modified
}
```

Pass the email **as received**: read then rewritten, it would no longer be identical. A valid signature only
proves the domain that signed, and anyone can sign for their own: compare `domain` with the `From` domain.

Some signatures expire after a few days: for an old email, pass its reception date as the second argument of
`verify()`.

The public key is read from DNS. For a cache or another resolver, give your own `TxtRecordResolver` to
`DkimVerifier`.

A receiving server passes the verdict downstream with the `Authentication-Results` header (RFC 8601), after
removing those already carrying its name:

```php
use UniversalMime\Security\AuthenticationResults\AuthenticationResults;

$header = AuthenticationResults::ofDkim('mx.example.org', ...$results)->toHeader();
// mx.example.org; dkim=pass header.d=example.com header.s=sel1
```

Other methods (`spf`, `dmarc`…) are added with `new AuthenticationResult($method, $result, $reason, $properties)`.

## Decrypting and verifying (S/MIME and PGP)

```php
use UniversalMime\Security\{GpgCommand, PgpReader, SmimeReader};

$smime = new SmimeReader();
$opened = $smime->decrypt($message, $certificatePem, $privateKeyPem);
$opened = $smime->verify($opened->content, ['/etc/ssl/my-ca.pem']);

$pgp = new PgpReader(new GpgCommand('/path/to/keyring'));
$opened = $pgp->decrypt($message, $passphrase);   // or verify($message)

$opened->content;  // Part
$opened->signers;  // PEM certificates or PGP fingerprints
```

Any failure throws a `SecurityException`, without returning the content. A valid signature says **who** signed:
comparing `signers` with the expected sender is up to the application.

## Split emails

An email too large for a relay is split into `message/partial` messages, cut at line ends. It must be 7bit:
attachments in base64, text in quoted-printable, which is what `Email` does.

```php
use UniversalMime\Reassembly\{PartialReassembler, PartialSplitter};

$fragments = (new PartialSplitter())->split($message, 512 * 1024); // the message alone if it fits

$reassembler = new PartialReassembler();                           // on arrival, in any order
$complete = $reassembler->add($fragment);                          // null while pieces are missing
```

## Delivery and read reports

A delivery status notification (DSN, RFC 3464) or a read receipt (MDN, RFC 8098) is the content of an ordinary
email:

```php
use UniversalMime\Report\{DeliveryStatusNotification, DispositionNotification, RecipientDeliveryStatus};

$dsn = new DeliveryStatusNotification('mx.example.net', [
    new RecipientDeliveryStatus('unknown@example.org', 'failed', '5.1.1', '550 5.1.1 User unknown'),
], 'Your message could not be delivered.', $original);   // original's headers attached

$mdn = DispositionNotification::answering($original, 'bob@example.org', 'Your message was displayed.');

$message = (new Email())->from('postmaster@example.net')->to('alice@example.com')->subject('Delivery failure')
    ->toMessage()->withReplacedContent($dsn->toPart());
```

An internationalised address switches the report to the `message/global-*` types (RFC 6533).

## Multilingual emails

A `multipart/multilingual` (RFC 8255) carries the same letter in several languages. `bestFor()` picks the
translation from the preferred languages (RFC 4647 matching), otherwise the part with no language:

```php
use UniversalMime\Email\MultilingualMessage;

$letter = MultilingualMessage::from($message)->bestFor(['fr-BE', 'en'], avoidMachineTranslation: true);
```

A `LanguageMatcherInterface` passed to `from()` replaces RFC 4647 matching with the application's own.

To write one: a preface for clients that do not know this type, then one `Translation` per language, the most
likely first, and last a part with no language (`zxx`) if there is one:

```php
use UniversalMime\Email\{MultilingualMessage, Translation, TranslationType};
use UniversalMime\Model\Part;

$content = MultilingualMessage::build(
    "Ce message est en plusieurs langues.\nThis message is in several languages.",
    new Translation('fr', 'Réunion décalée', Part::text('La réunion passe à 15 h.'), TranslationType::Original),
    new Translation('en', 'Meeting moved', Part::text('The meeting moves to 3 pm.'), TranslationType::Automated),
);
$message = (new Email())->from('a@example.com')->to('b@example.com')->subject('Réunion / Meeting')
    ->toMessage()->withReplacedContent($content);
```

## Archived web pages (MHTML)

`RelatedDocument` reads and writes a `multipart/related` whose resources are referred to by `cid:` or by
`Content-Location` (RFC 2557), like a `.mht` file:

```php
use UniversalMime\Mhtml\RelatedDocument;

$document = RelatedDocument::from($message);
$image = $document->resolve('images/logo.gif');   // URI relative to the page, or absolute, or "cid:"

$part = RelatedDocument::build($html, ['img/logo.png' => AttachedFile::fromPath('/site/logo.png')], 'https://site.example/');
file_put_contents('page.mht', "MIME-Version: 1.0\r\n" . UniversalMime::write($part));
```

With the page's address, each resource gets an absolute URI, the form browsers open. A base set by the page
itself (`<base href>`) is passed to `resolve()`: the HTML is not parsed.

## Limits

- S/MIME signs with RSA or an elliptic curve and encrypts with AES-256-CBC. PGP pasted into a text is not
  handled.
- DKIM: DNS answers are not cached. ARC, SPF and DMARC are not handled.
- An attached email (`message/rfc822`) in 8bit cannot be signed: attach it as `application/octet-stream`.
- S/MIME goes through temporary files, readable only by the current user and then deleted.
