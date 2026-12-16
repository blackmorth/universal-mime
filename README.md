# UniversalMime

Lire et écrire n'importe quel message MIME en PHP, quel que soit le protocole qui le transporte. Un appel SIP,
un chat MSRP, un envoi de formulaire HTTP et un email partagent les mêmes headers, les mêmes types et les
mêmes multiparts : ici, ils partagent aussi le même modèle.

| Protocole | Messages | Particularités prises en charge |
|---|---|---|
| **SIP** | requêtes et réponses | formes abrégées (`c:`, `l:`…), SDP, corps multipart, `message/sipfrag` |
| **MSRP** | `SEND`, `REPORT`, réponses | ligne de fin, découpage et réassemblage des chunks |
| **CPIM** | `message/cpim` | enveloppe et contenu MIME |
| **RTSP** | requêtes et réponses | SDP, corps délimité par `Content-Length` |
| **HTTP/1.x** | requêtes et réponses | `chunked`, `gzip`, `deflate`, formulaires et fichiers, `multipart/*` |
| **HTTP/2, HTTP/3** | requêtes et réponses | HPACK, QPACK, trailers |
| **Email** | tout message internet | composition, pièces jointes, S/MIME, PGP, DKIM, avis de remise |

Le texte des RFC fait référence : [docs/rfc.md](docs/rfc.md) donne la couverture, RFC par RFC.

PHP 8.2+ et extension `zlib`. Facultatifs : `openssl` (S/MIME, DKIM), `sodium` (DKIM en Ed25519), `intl`
(domaines accentués), `fileinfo` (type d'un fichier joint) et le programme `gpg` (PGP).

## Installation

```sh
composer require universalmime/universalmime
```

## Lire

Le protocole est reconnu à la première ligne :

```php
use UniversalMime\UniversalMime;

$message = UniversalMime::parse($raw);

$message->startLine?->protocol;             // "SIP", "HTTP", "RTSP", "MSRP" ; startLine est null pour un email
$message->startLine?->method;               // "INVITE" ; null pour une réponse
$message->startLine?->statusCode;           // 200 ; null pour une requête
$message->headers->get('Call-ID')?->value;
$message->contentType()->mime();            // "application/sdp"
$message->body?->contents();                // corps décodé ; null si le message est multipart

foreach ($message->parts as $part) {
    $part->contentType()->mime();
    $part->body->contents();
    $part->textContents();                  // texte converti en UTF-8 d'après son charset
    $part->children;                        // parties d'un multipart imbriqué
}
```

Depuis une connexion, message après message :

```php
use UniversalMime\Parser\Stream\ResourceStream;

$stream = new ResourceStream($handle);      // flux bloquant
$message = UniversalMime::parse($stream);
```

La fin du message vient de `Content-Length`, de `Transfer-Encoding: chunked`, ou de la ligne de fin en MSRP.
Lire le corps en entier avant d'analyser le message suivant.

`Message` et `Part` implémentent `Entity` (l'entité MIME de la RFC 2045) : `headers()`, `body()`,
`bodyParts()`, `content()`, `contentType()`. Ce qui lit un contenu (signatures, MHTML, messages joints,
visiteurs) accepte l'un comme l'autre.

## Écrire

```php
use UniversalMime\Model\{Body, Header, HeaderBag, Message, Part, StartLine};

$raw = UniversalMime::write($message);
```

Les corps du modèle sont toujours **décodés** ; `Content-Transfer-Encoding`, `Content-Encoding` et
`Transfer-Encoding` disent comment les encoder à l'écriture. `Content-Length` et les boundaries sont gérés par
la bibliothèque. Un retour à la ligne dans un header lève une `WriteException`.

Le modèle est immuable : `$headers->with('Subject', '…')` rend une nouvelle instance. Les classes du bloc
ci-dessus servent dans tous les exemples qui suivent.

## SIP

Un appel d'urgence porte à la fois l'offre SDP et la position de l'appelant (RFC 6442) :

```php
$invite = Message::withContent(
    StartLine::request('INVITE', 'urn:service:sos', 'SIP', '2.0'),
    new HeaderBag([
        new Header('Via', 'SIP/2.0/TCP pc33.example.com;branch=z9hG4bK776asdhds'),
        new Header('From', '<sip:alice@example.com>;tag=1928301774'),
        new Header('To', '<urn:service:sos>'),
        new Header('Call-ID', 'a84b4c76e66710'),
        new Header('CSeq', '314159 INVITE'),
        new Header('Geolocation', '<cid:position@example.com>'),
    ]),
    Part::multipart(
        'mixed',
        new Part(new HeaderBag([new Header('Content-Type', 'application/sdp')]), Body::fromString($sdp)),
        new Part(
            new HeaderBag([
                new Header('Content-Type', 'application/pidf+xml'),
                new Header('Content-ID', '<position@example.com>'),
            ]),
            Body::fromString($pidf)
        ),
    ),
);
$raw = UniversalMime::write($invite);
```

Les formes abrégées sont lues comme les longues : `$headers->get('Call-ID')` trouve aussi `i:`.

Après un transfert d'appel, le `NOTIFY` contient un fragment de réponse SIP, qui s'ouvre à part :

```php
$notify = UniversalMime::parse(
    "NOTIFY sip:alice@example.com SIP/2.0\r\nEvent: refer\r\n"
    . "Content-Type: message/sipfrag;version=2.0\r\nContent-Length: 16\r\n\r\nSIP/2.0 200 OK\r\n"
);
UniversalMime::open($notify)?->startLine?->statusCode; // 200 : le transfert a abouti
```

Pour en écrire un, `UniversalMime::writeSipFragment($fragment)` rend la start-line et les headers donnés, sans
rien ajouter : ni `MIME-Version`, ni `Content-Length` sans corps (RFC 3420).

## MSRP et CPIM

Un message de chat dans son enveloppe CPIM, transporté par MSRP :

```php
use UniversalMime\Model\CpimMessage;

$cpim = new CpimMessage(
    new HeaderBag([
        new Header('From', 'Alice <sip:alice@example.com>'),
        new Header('To', 'Bob <sip:bob@example.com>'),
        new Header('DateTime', '2026-12-14T10:00:00Z'),
    ]),
    Part::text('Bonjour')
);

$send = new Message(
    StartLine::msrpRequest('a786hjs2', 'SEND'),
    new HeaderBag([
        new Header('To-Path', 'msrp://bob.example.com:8888/9di4eae923wzd;tcp'),
        new Header('From-Path', 'msrp://alice.example.com:7777/iau39soe2843z;tcp'),
        new Header('Message-ID', '87652491'),
        new Header('Content-Type', 'message/cpim'),
    ]),
    Body::fromString(UniversalMime::writeCpim($cpim)),
);
```

Un message long se découpe à l'envoi, et se réassemble à la réception même si les chunks arrivent en désordre :

```php
use UniversalMime\Reassembly\{MsrpChunker, MsrpReassembler};

$chunks = (new MsrpChunker())->split($send);

$reassembler = new MsrpReassembler();       // une instance par session
foreach ($chunks as $chunk) {
    $complete = $reassembler->add($chunk);  // null tant qu'il manque des morceaux
}

$chat = UniversalMime::open($complete); // CpimMessage
$chat->headers->get('From')?->value;
$chat->content->textContents();             // "Bonjour"
```

## RTSP

```php
$describe = UniversalMime::write(new Message(
    StartLine::request('DESCRIBE', 'rtsp://camera.example.com/flux', 'RTSP', '2.0'),
    new HeaderBag([new Header('CSeq', '312'), new Header('Accept', 'application/sdp')]),
));

$response = UniversalMime::parse(
    "RTSP/2.0 200 OK\r\nCSeq: 312\r\nContent-Type: application/sdp\r\nContent-Length: 5\r\n\r\nv=0\r\n"
);
$response->body?->contents();               // le SDP du flux
```

## HTTP

Les champs et fichiers d'un formulaire, sans passer par `$_POST` ni `$_FILES` :

```php
$request = UniversalMime::parse($rawRequest);

foreach ($request->parts as $part) {        // multipart/form-data
    $disposition = $part->headers->contentDisposition();
    $disposition?->getParam('name')?->value;
    $disposition?->filename();              // null pour un champ simple
    $part->body->contents();
}
```

Une réponse compressée : le corps reste en clair dans le modèle.

```php
$raw = UniversalMime::write(new Message(
    StartLine::response('HTTP', '1.1', 200, 'OK'),
    new HeaderBag([
        new Header('Content-Type', 'application/json'),
        new Header('Content-Encoding', 'gzip'),
        new Header('Transfer-Encoding', 'chunked'),
    ]),
    Body::fromString('{"ok":true}'),
));
```

`multipart/byteranges`, `multipart/related` (SOAP avec pièces jointes, MTOM) et les autres multiparts se lisent
de la même façon.

### HTTP/2 et HTTP/3

```php
use UniversalMime\Http\{Http2Reader, Http2Writer, Http3Reader, Http3Writer};

$reader = new Http2Reader();                   // une instance par sens de connexion
foreach ($reader->feed($bytes) as $received) { // octets après TLS, découpés n'importe où
    $received->streamId;
    $received->message;                        // même modèle que HTTP/1.1
}
$bytes = (new Http2Writer())->write($request, streamId: 1);

$message = (new Http3Reader())->read($streamId, $streamContents); // contenu complet d'un flux QUIC
$bytes = (new Http3Writer())->write($request);
```

La bibliothèque traite les messages, pas la connexion : TLS, QUIC, contrôle de flux, SETTINGS et PING restent
au client ou au serveur qui l'utilise.

## Email

```php
use UniversalMime\Email\{AttachedFile, Email};

$email = (new Email())
    ->from('"Dupont, Élodie" <elodie@example.com>')
    ->to('bob@example.com')
    ->subject('Réunion décalée')
    ->text('Bonjour')
    ->attach(AttachedFile::fromPath('/rapports/12.pdf', 'résumé.pdf'));

$raw = UniversalMime::write($email->toMessage());
```

[docs/email.md](docs/email.md) décrit la suite : HTML et images intégrées, destinataires, texte coulant
(format=flowed), signature DKIM et sa vérification, S/MIME, PGP, emails découpés, avis de remise et de
lecture, emails multilingues, pages web archivées (MHTML).

## Messages dans un message

`UniversalMime::open($part)` ouvre le message contenu dans une partie ou dans un autre message : email
transféré (`message/rfc822`, `message/global`), avis de remise (`message/delivery-status`) ou de lecture
(`message/disposition-notification`), `message/cpim`, `message/sip`,
`message/sipfrag`, `message/http`. Il rend `null` si le contenu n'est pas un message.

## Parcourir un message

`MessageWalker` descend dans un message, ses parties et les messages qu'elles contiennent, et appelle
un `MessageVisitor` à chaque étape. La récursion n'est donc écrite qu'une fois, et elle s'arrête à
64 niveaux. Trois visiteurs sont fournis : `JsonVisitor` (structure, tailles et encodages des corps ;
contenu des corps avec `withContents: true`), `DotGraphVisitor` (arbre pour Graphviz) et
`DebugVisitor` (texte indenté).

```php
$visitor = new DotGraphVisitor();
(new MessageWalker())->walk(UniversalMime::parse($mhtml), $visitor);
file_put_contents('arbre.dot', $visitor->toDot()); // dot -Tsvg arbre.dot > arbre.svg
```

Pour un besoin propre, étendre `AbstractMessageVisitor` et ne surcharger que les étapes utiles.

## Encodages

`7bit`, `8bit`, `binary`, `base64`, `quoted-printable`, `uuencode`, `gzip`, `deflate`, `chunked`.
Avec un encodage inconnu (`br`…), le corps est rendu encore encodé, et réécrit tel quel.

Pour en ajouter un, écrire un `TransferDecoderInterface` portant l'attribut `#[TransferEncoding('br')]` :

```php
$parser = ParserFactory::message(TransferEncodingRegistry::withDefaults(BrotliDecoder::class));
```

À l'écriture, de même avec `TransferEncoderInterface` et `new MessageWriter(TransferEncoderRegistry::withDefaults(new BrotliEncoder()))`.

## Intégration

Chaque point où une application peut brancher son propre code a un contrat :

| Contrat | Rôle | Fourni |
|---|---|---|
| `StreamInterface` | source des octets lus | chaîne, ressource PHP |
| `TransferDecoderInterface`, `TransferEncoderInterface` | encodages de transfert et de contenu | base64, gzip, chunked… |
| `TxtRecordResolver` | DNS des clés DKIM | `dns_get_record` |
| `MessageSplitterInterface` | découpage d'un message trop gros | `PartialSplitter`, `MsrpChunker` |
| `MessageReassemblerInterface` | recollage des morceaux | `PartialReassembler`, `MsrpReassembler` |
| `LanguageMatcherInterface` | choix de langue d'un email multilingue | RFC 4647 |
| `MultipartReport` (classe abstraite) | autres rapports `multipart/report` | avis de remise et de lecture |
| `AttachmentSource` | fichier joint ou intégré | `AttachedFile` (en mémoire), `StreamedFile` (lu à l'écriture) |
| `MessageVisitor` | parcours d'un message et de ses parties | `JsonVisitor`, `DotGraphVisitor`, `DebugVisitor` |

## Limites

- Les parties d'un `multipart/signed` lu sont réécrites à l'octet près, et `$part->raw` donne les octets
  vérifiés.
- Les headers propres à un protocole (`Via`, `Contact`, `Transport`…) sont rendus comme du texte.
- Le corps décodé tient en mémoire, sans plafond : limiter la taille en amont pour des données non
  fiables, surtout compressées.
- Un corps plus court que son `Content-Length` est accepté. Un corps chunked tronqué lève une `ParseException`.
- Sans `Content-Length` ni `chunked`, une requête HTTP et un message RTSP n'ont pas de corps ; une réponse
  HTTP va jusqu'à la fin du flux, un message SIP jusqu'à la fin du datagramme. Les réponses HTTP 1xx, 204
  et 304 n'ont jamais de corps.
- Des données gzip ou deflate invalides donnent un corps vide.
- Au-delà de 32 multipart imbriqués, une partie est gardée telle quelle, sans être découpée : la limite protège
  la pile d'appels.
- Un message sans aucun header valide s'écrit avec une ligne vide puis le corps. Si ce corps commence par une
  ligne de requête ou de statut, la relecture y voit une requête SIP, RTSP ou HTTP : une ligne vide en tête
  est tolérée (RFC 9112 §2.2, RFC 3261 §7.5).
- RTSP : les données binaires entrelacées dans la connexion (`$`, RFC 7826 §14) ne sont pas traitées.
- Les trailers sont lus et écrits en HTTP/2 et HTTP/3, mais ignorés en HTTP/1.1. Les réponses provisoires (103…)
  HTTP/2 et HTTP/3 ne sont pas rendues.
- La réponse à une requête HTTP `HEAD` ne peut pas être reconnue sans la requête.

## Développement

```sh
composer install
composer check   # format, PHPStan niveau max, tests
```
