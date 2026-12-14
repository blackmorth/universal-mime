# UniversalMime

Lecture **et** écriture de tout message MIME en PHP : email, HTTP/1.x, HTTP/2, HTTP/3, SIP, RTSP, MSRP
et CPIM. PHP 8.2+ et extension `zlib`. Facultatifs : `openssl` pour S/MIME et DKIM,
`sodium` pour DKIM en Ed25519, `intl` pour les domaines accentués, `fileinfo` pour deviner le type d'un
fichier, et le programme `gpg` pour PGP.

## Par rapport à symfony/mime

`symfony/mime` construit des emails à envoyer. UniversalMime le fait aussi, et va plus loin :

| | symfony/mime | UniversalMime |
|---|---|---|
| Composer un email : adresses, images intégrées, pièces jointes | oui | oui |
| Signer (DKIM, S/MIME, PGP) et chiffrer | oui | oui |
| Lire un message reçu | non | oui |
| Lire puis réécrire un message | non | oui |
| Messages HTTP, SIP, RTSP, MSRP, CPIM | non | oui |
| Ouvrir un email transféré, un avis de remise | non | oui |
| Lecture depuis une socket, message par message | non | oui |
| Déchiffrer et vérifier S/MIME et PGP, vérifier DKIM | non | oui |
| Gabarits Twig, version texte tirée du HTML, envoi par `symfony/mailer` | oui | non |

## Lire un message

```php
use UniversalMime\UniversalMime;

$message = UniversalMime::parse($raw); // chaîne ou StreamInterface

$message->startLine?->method;                  // "INVITE" ; startLine est null pour un email
$message->headers->get('Subject')?->value;     // décodé, en UTF-8
$message->headers->contentType()?->mime();     // "multipart/mixed"
$message->body?->contents();                   // corps décodé ; null si le message est multipart

foreach ($message->parts as $part) {
    $part->headers->contentDisposition()?->filename();
    $part->body->contents();
    $part->children;                           // parties d'un multipart imbriqué
}
```

`$part->textContents()` rend un texte converti en UTF-8 d'après son charset.

Un message contenu dans un autre (`message/rfc822`, `message/cpim`, `message/sip`, `message/http`,
`message/delivery-status`…) s'ouvre à la demande :

```php
$inner = UniversalMime::open($part); // Message, CpimMessage, ou null si ce n'est pas un message
```

Depuis une socket ou un fichier :

```php
use UniversalMime\Parser\Stream\ResourceStream;

$stream = new ResourceStream($handle); // flux bloquant
$message = UniversalMime::parse($stream);
```

Le corps est délimité par `Transfer-Encoding: chunked` ou `Content-Length`, ou par la ligne de fin en MSRP.
Sur une connexion persistante, lire le corps en entier avant d'analyser le message suivant.

## Composer un email

```php
use UniversalMime\Email\{AttachedFile, Email};

$email = (new Email())
    ->from('"Dupont, Élodie" <elodie@example.com>')
    ->to('bob@example.com', 'Équipe <equipe@example.com>')
    ->bcc('archive@example.com')               // jamais écrit dans le message
    ->subject('Réunion décalée')
    ->text('Bonjour')
    ->html('<p>Bonjour</p><img src="cid:logo.png">')
    ->embed(AttachedFile::fromPath('/images/logo.png'))
    ->attach(AttachedFile::fromPath('/rapports/12.pdf', 'résumé.pdf'))
    ->header('Auto-Submitted', 'auto-generated');

$raw = UniversalMime::write($email->toMessage()); // Date et Message-ID ajoutés

// Pour l'envoi SMTP, que la bibliothèque ne fait pas :
$email->envelopeSender()->toWire();               // MAIL FROM
foreach ($email->recipients() as $recipient) {    // RCPT TO, copies cachées comprises
    $recipient->toWire();
}
```

`answering($message)` range l'email dans la conversation du message reçu. `Email` est immuable : garder
la valeur rendue par chaque méthode.

Les adresses d'un message reçu se lisent avec `AddressList::parse($headers->get('To')->value)->addresses()`.

## Signer et chiffrer un email

```php
use UniversalMime\Security\{DkimSigner, GpgCommand, PgpEncrypter, PgpSigner, SmimeEncrypter, SmimeSigner};

$message = $email->toMessage();

// S/MIME : signer, puis chiffrer
$message = (new SmimeSigner($certificatePem, $privateKeyPem, $passphrase))->sign($message);
$message = (new SmimeEncrypter($recipientCertificatePem))->encrypt($message);

// ou PGP/MIME
$gpg = new GpgCommand('/chemin/du/trousseau');
$message = (new PgpSigner($gpg, $fingerprint, $passphrase))->sign($message);
$message = (new PgpEncrypter($gpg, $recipientFingerprint))->encrypt($message);

// DKIM en dernier, sur le texte final
$raw = (new DkimSigner('example.com', 'selecteur', $dkimPrivateKeyPem))->sign(UniversalMime::write($message));
```

S/MIME et PGP ne protègent que le contenu : `Subject`, `From` et `To` restent lisibles et non signés.

## Écrire un message

```php
use UniversalMime\Model\{Body, Header, HeaderBag, Message, Part, StartLine};

// Email
echo UniversalMime::write(Message::withContent(
    null,
    new HeaderBag([
        new Header('From', 'Élodie <elodie@example.com>'),
        new Header('Subject', 'Réunion décalée'),
    ]),
    Part::multipart(
        'mixed',
        Part::multipart('alternative', Part::text('Bonjour'), Part::text('<p>Bonjour</p>', 'html')),
        Part::attachment($pdf, 'résumé.pdf', 'application/pdf'),
    ),
));

// SIP
echo UniversalMime::write(new Message(
    StartLine::request('INVITE', 'sip:bob@example.com', 'SIP', '2.0'),
    new HeaderBag([new Header('Content-Type', 'application/sdp')]),
    Body::fromString($sdp),
));
```

CPIM dans MSRP :

```php
use UniversalMime\Model\CpimMessage;

$cpim = new CpimMessage(new HeaderBag([new Header('From', '<sip:alice@example.com>')]), Part::text('Bonjour'));

echo UniversalMime::write(new Message(
    StartLine::msrpRequest('a786hjs2', 'SEND'),
    new HeaderBag([new Header('Content-Type', 'message/cpim')]),
    Body::fromString(UniversalMime::writeCpim($cpim)),
));
```

Les corps du modèle sont toujours **décodés** ; `Content-Transfer-Encoding`, `Content-Encoding` et
`Transfer-Encoding` disent comment les encoder à l'écriture. `Content-Length`, `MIME-Version` et les
boundaries sont gérés par la bibliothèque. Un retour à la ligne dans un header lève une `WriteException`.

Le modèle est immuable : `$headers->with('Subject', '…')` rend une nouvelle instance.

## Vérifier la signature DKIM d'un email reçu

```php
use UniversalMime\Security\DkimVerifier;

foreach ((new DkimVerifier())->verify($raw) as $result) { // un résultat par signature, vide si non signé
    $result->isValid();
    $result->status;         // Pass, Fail, Policy, TemporaryError (DNS muet : réessayer), PermanentError
    $result->reason;         // "Le corps a été modifié."
    $result->domain;         // domaine qui a signé
    $result->signedHeaders;  // les autres headers ont pu être modifiés
}
```

Donner l'email **tel que reçu** : lu puis réécrit, il ne serait plus identique. Une signature valide ne prouve
que le domaine qui a signé, et n'importe qui peut signer pour le sien : comparer `domain` au domaine du `From`.

Certaines signatures expirent après quelques jours : pour un email ancien, donner sa date de réception en second
argument de `verify()`.

La clé publique est lue dans le DNS. Pour un cache ou un autre résolveur, donner son propre
`TxtRecordResolver` à `DkimVerifier`.

## Messages découpés

```php
use UniversalMime\Reassembly\{MsrpChunker, MsrpReassembler, PartialReassembler};

$reassembler = new MsrpReassembler();          // une instance par session ; PartialReassembler pour message/partial
$complete = $reassembler->add($message);       // null tant qu'il manque des morceaux

$chunks = (new MsrpChunker())->split($message); // à l'envoi
```

## Déchiffrer et vérifier (S/MIME et PGP)

```php
use UniversalMime\Security\{GpgCommand, PgpReader, SmimeReader};

$smime = new SmimeReader();
$opened = $smime->decrypt($message, $certificatePem, $privateKeyPem);
$opened = $smime->verify($opened->content, ['/etc/ssl/ma-ca.pem']);

$pgp = new PgpReader(new GpgCommand('/chemin/du/trousseau'));
$opened = $pgp->decrypt($message, $passphrase);   // ou verify($message)

$opened->content;  // Part
$opened->signers;  // certificats PEM ou empreintes PGP
```

Tout échec lève une `SecurityException`, sans rendre le contenu. Une signature valide dit **qui** a signé :
comparer `signers` à l'expéditeur attendu reste à l'application.

## HTTP/2 et HTTP/3

```php
use UniversalMime\Http\{Http2Reader, Http2Writer, Http3Reader, Http3Writer};

$reader = new Http2Reader();                   // une instance par sens de connexion
foreach ($reader->feed($bytes) as $received) { // octets après TLS, découpés n'importe où
    $received->streamId;
    $received->message;                        // même modèle que HTTP/1.1
}
$bytes = (new Http2Writer())->write($message, streamId: 1);

$message = (new Http3Reader())->read($streamId, $streamContents); // contenu complet d'un flux QUIC
$bytes = (new Http3Writer())->write($message);
```

La bibliothèque traite les messages, pas la connexion : TLS, QUIC, contrôle de flux, SETTINGS et PING restent
au client ou au serveur qui l'utilise.

## Encodages

`7bit`, `8bit`, `binary`, `base64`, `quoted-printable`, `uuencode`, `gzip`, `deflate`, `chunked`.
Avec un encodage inconnu (`br`…), le corps est rendu encore encodé, et réécrit tel quel.

Pour en ajouter un, écrire un `TransferDecoderInterface` portant l'attribut `#[TransferEncoding('br')]` :

```php
$parser = ParserFactory::message(TransferEncodingRegistry::withDefaults(BrotliDecoder::class));
```

À l'écriture, de même avec `TransferEncoderInterface` et `new MessageWriter(TransferEncoderRegistry::withDefaults(new BrotliEncoder()))`.

## Limites

- Les parties d'un `multipart/signed` lu sont réécrites à l'octet près, et `$part->raw` donne les octets
  vérifiés.
- S/MIME signe avec RSA ou une courbe elliptique et chiffre en AES-256-CBC. Le PGP collé dans un texte
  n'est pas traité.
- DKIM : les réponses du DNS ne sont pas gardées en cache. ARC, SPF et DMARC ne sont pas traités.
- Un email joint (`message/rfc822`) en 8bit ne peut pas être signé : le joindre en `application/octet-stream`.
- S/MIME passe par des fichiers temporaires, lisibles par le seul utilisateur courant puis effacés.
- Le corps décodé tient en mémoire, sans plafond : limiter la taille en amont pour des données non
  fiables, surtout compressées.
- Un corps plus court que son `Content-Length` est accepté. Un corps chunked tronqué lève une `ParseException`.
- Des données gzip ou deflate invalides donnent un corps vide.
- Les trailers sont lus et écrits en HTTP/2 et HTTP/3, mais ignorés en HTTP/1.1. Les réponses provisoires (103…)
  HTTP/2 et HTTP/3 ne sont pas rendues.
- La réponse à une requête HTTP `HEAD` ne peut pas être reconnue sans la requête.

## Conformité

Le texte des RFC fait référence : [docs/rfc.md](docs/rfc.md) donne la couverture, RFC par RFC, et
`tests/RfcExamplesTest.php` reprend leurs exemples.

## Développement

```sh
composer install
composer check   # format, PHPStan niveau max, tests
```
