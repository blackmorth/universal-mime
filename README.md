# UniversalMime

Lecture et écriture de messages MIME en PHP : emails, HTTP/1.x et SIP. PHP 8.2+, extension `zlib`.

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

Depuis une socket ou un fichier :

```php
use UniversalMime\Parser\Stream\ResourceStream;

$stream = new ResourceStream($handle); // flux bloquant
$message = UniversalMime::parse($stream);
```

Le corps d'un message HTTP ou SIP est délimité par `Transfer-Encoding: chunked` ou `Content-Length`.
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

Les corps du modèle sont toujours **décodés** ; `Content-Transfer-Encoding`, `Content-Encoding` et
`Transfer-Encoding` disent comment les encoder à l'écriture. `Content-Length`, `MIME-Version` et les
boundaries sont gérés par la bibliothèque. Un retour à la ligne dans un header lève une `WriteException`.

Le modèle est immuable : `$headers->with('Subject', '…')` rend une nouvelle instance.

## Encodages

`7bit`, `8bit`, `binary`, `base64`, `quoted-printable`, `gzip`, `deflate`, `chunked`. Avec un encodage
inconnu (`br`…), le corps est rendu encore encodé, et réécrit tel quel.

## Limites

- Un multipart est réassemblé à l'écriture : ne pas réécrire un message `multipart/signed` en
  espérant garder sa signature valide.
- Le corps décodé tient en mémoire, sans plafond : limiter la taille en amont pour des données non
  fiables, surtout compressées.
- Un corps plus court que son `Content-Length` est accepté. Un corps chunked tronqué lève une `ParseException`.
- Des données gzip ou deflate invalides donnent un corps vide.
- Les trailers HTTP sont ignorés. Un `message/rfc822` n'est pas ouvert automatiquement :
  `UniversalMime::parse($part->body->contents())`.
- La réponse à une requête HTTP `HEAD` ne peut pas être reconnue sans la requête.

## Développement

```sh
composer install
composer check   # format, PHPStan niveau max, tests
```
