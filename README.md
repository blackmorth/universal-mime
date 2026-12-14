# UniversalMime

Lecture **et** écriture de tout message MIME en PHP : email, HTTP/1.x, SIP, RTSP, MSRP et CPIM.
PHP 8.2+, extension `zlib`, aucune autre dépendance.

## Par rapport à symfony/mime

`symfony/mime` construit des emails à envoyer. UniversalMime commence là où il s'arrête :

| | symfony/mime | UniversalMime |
|---|---|---|
| Écrire un email | oui | oui |
| Lire un message reçu | non | oui |
| Lire puis réécrire un message | non | oui |
| Messages HTTP, SIP, RTSP, MSRP, CPIM | non | oui |
| Ouvrir un email transféré, un avis de remise | non | oui |
| Lecture depuis une socket, message par message | non | oui |
| Signature DKIM et S/MIME, gabarits Twig, détection du type d'un fichier | oui | non |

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
  à vérifier. La vérification elle-même, comme le déchiffrement S/MIME ou PGP, reste à l'application.
- Les fragments `message/partial` ne sont pas réassemblés. HTTP/2 et HTTP/3, binaires, ne sont pas lus.
- Le corps décodé tient en mémoire, sans plafond : limiter la taille en amont pour des données non
  fiables, surtout compressées.
- Un corps plus court que son `Content-Length` est accepté. Un corps chunked tronqué lève une `ParseException`.
- Des données gzip ou deflate invalides donnent un corps vide.
- Les trailers HTTP sont ignorés.
- La réponse à une requête HTTP `HEAD` ne peut pas être reconnue sans la requête.

## Conformité

Le texte des RFC fait référence : [docs/rfc.md](docs/rfc.md) donne la couverture, RFC par RFC, et
`tests/RfcExamplesTest.php` reprend leurs exemples.

## Développement

```sh
composer install
composer check   # format, PHPStan niveau max, tests
```
