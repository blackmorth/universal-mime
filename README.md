# UniversalMime

Read and write any MIME message in PHP, whatever protocol carries it. A SIP call, an MSRP chat, an HTTP form
upload and an email share the same headers, the same media types and the same multiparts: here, they also
share the same model.

| Protocol | Messages | Supported specifics |
|---|---|---|
| **SIP** | requests and responses | compact forms (`c:`, `l:`…), SDP, multipart bodies, `message/sipfrag` |
| **MSRP** | `SEND`, `REPORT`, responses | end-line, chunk splitting and reassembly |
| **CPIM** | `message/cpim` | envelope and MIME content |
| **RTSP** | requests and responses | SDP, body delimited by `Content-Length` |
| **HTTP/1.x** | requests and responses | `chunked`, `gzip`, `deflate`, forms and files, `multipart/*` |
| **HTTP/2, HTTP/3** | requests and responses | HPACK, QPACK, trailers |
| **Email** | any internet message | composition, attachments, S/MIME, PGP, DKIM, delivery reports |

The RFC text is the reference: [docs/rfc.md](docs/rfc.md) gives the coverage, RFC by RFC.

PHP 8.2+ and the `zlib` extension. Optional: `openssl` (S/MIME, DKIM), `sodium` (Ed25519 DKIM), `intl`
(internationalised domains), `fileinfo` (type of an attached file) and the `gpg` program (PGP).

## Installation

```sh
composer require universalmime/universalmime
```

## Reading

The protocol is recognised from the first line:

```php
use UniversalMime\UniversalMime;

$message = UniversalMime::parse($raw);

$message->startLine?->protocol;             // "SIP", "HTTP", "RTSP", "MSRP"; startLine is null for an email
$message->startLine?->method;               // "INVITE"; null for a response
$message->startLine?->statusCode;           // 200; null for a request
$message->headers->get('Call-ID')?->value;
$message->contentType()->mime();            // "application/sdp"
$message->body?->contents();                // decoded body; null if the message is multipart

foreach ($message->parts as $part) {
    $part->contentType()->mime();
    $part->body->contents();
    $part->textContents();                  // text converted to UTF-8 from its charset
    $part->children;                        // parts of a nested multipart
}
```

From a connection, message after message:

```php
use UniversalMime\Parser\Stream\ResourceStream;

$stream = new ResourceStream($handle);      // blocking stream
$message = UniversalMime::parse($stream);
```

The end of the message comes from `Content-Length`, from `Transfer-Encoding: chunked`, or from the MSRP
end-line. Read the whole body before parsing the next message.

`Message` and `Part` implement `Entity` (the MIME entity of RFC 2045): `headers()`, `body()`,
`bodyParts()`, `content()`, `contentType()`. Whatever reads content (signatures, MHTML, attached messages,
visitors) accepts either.

## Writing

```php
use UniversalMime\Model\{Body, Header, HeaderBag, Message, Part, StartLine};

$raw = UniversalMime::write($message);
```

Bodies in the model are always **decoded**; `Content-Transfer-Encoding`, `Content-Encoding` and
`Transfer-Encoding` say how to encode them when writing. `Content-Length` and boundaries are handled by the
library. A line break in a header throws a `WriteException`.

The model is immutable: `$headers->with('Subject', '…')` returns a new instance. The classes imported above
are used in all the examples that follow.

## SIP

An emergency call carries both the SDP offer and the caller's location (RFC 6442):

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

Compact forms are read like long ones: `$headers->get('Call-ID')` also finds `i:`.

The SIP headers read as values, on demand, from the same `HeaderBag`:

```php
use UniversalMime\Sip\SipHeaders;

$sip = SipHeaders::of($message);
$sip->topVia()?->branch();          // "z9hG4bKnashds8": the transaction
$sip->vias();                       // every hop, nearest first, across Via headers and commas
$sip->cseq()?->sequence;            // 314159, with ->method
$sip->from()?->tag();               // the dialog, with $sip->to()?->tag() and $sip->callId()
$sip->contacts();                   // SipAddress: uri, displayName, parameters
$sip->recordRoutes();               // also routes()
$sip->authentication('Proxy-Authorization')[0]?->parameter('nonce');
```

`Via`, `CSeq`, `SipAddress` and `Authentication` also build values, written back as read
(`toHeaderValue()`): quoting is kept, which Digest servers check. A malformed header throws a
`ParseException` only when asked for.

After a call transfer, the `NOTIFY` holds a fragment of a SIP response, which opens on its own:

```php
$notify = UniversalMime::parse(
    "NOTIFY sip:alice@example.com SIP/2.0\r\nEvent: refer\r\n"
    . "Content-Type: message/sipfrag;version=2.0\r\nContent-Length: 16\r\n\r\nSIP/2.0 200 OK\r\n"
);
UniversalMime::open($notify)?->startLine?->statusCode; // 200: the transfer succeeded
```

To write one, `UniversalMime::writeSipFragment($fragment)` returns the given start-line and headers, adding
nothing: no `MIME-Version`, and no `Content-Length` without a body (RFC 3420).

## MSRP and CPIM

A chat message in its CPIM envelope, carried by MSRP:

```php
use UniversalMime\Model\CpimMessage;

$cpim = new CpimMessage(
    new HeaderBag([
        new Header('From', 'Alice <sip:alice@example.com>'),
        new Header('To', 'Bob <sip:bob@example.com>'),
        new Header('DateTime', '2026-12-14T10:00:00Z'),
    ]),
    Part::text('Hello')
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

A long message is split when sent, and reassembled on receipt even if the chunks arrive out of order:

```php
use UniversalMime\Reassembly\{MsrpChunker, MsrpReassembler};

$chunks = (new MsrpChunker())->split($send);

$reassembler = new MsrpReassembler();       // one instance per session
foreach ($chunks as $chunk) {
    $complete = $reassembler->add($chunk);  // null while pieces are missing
}

$chat = UniversalMime::open($complete);     // CpimMessage
$chat->headers->get('From')?->value;
$chat->content->textContents();             // "Hello"
```

## RTSP

```php
$describe = UniversalMime::write(new Message(
    StartLine::request('DESCRIBE', 'rtsp://camera.example.com/stream', 'RTSP', '2.0'),
    new HeaderBag([new Header('CSeq', '312'), new Header('Accept', 'application/sdp')]),
));

$response = UniversalMime::parse(
    "RTSP/2.0 200 OK\r\nCSeq: 312\r\nContent-Type: application/sdp\r\nContent-Length: 5\r\n\r\nv=0\r\n"
);
$response->body?->contents();               // the stream's SDP
```

Once RTP runs over the RTSP connection, binary frames come between the messages:

```php
$connection = new RtspConnectionReader($socketStream);
while (($next = $connection->next()) !== null) {
    if ($next instanceof InterleavedFrame) {
        $next->channel;                     // set by the Transport header: RTP, then RTCP
        $next->payload;
    } else {
        $next->body?->contents();           // a message: read its body before the next one
    }
}

$socketStream->write((new InterleavedFrame(0, $rtpPacket))->toBytes());
```

## HTTP

The fields and files of a form, without going through `$_POST` or `$_FILES`:

```php
$request = UniversalMime::parse($rawRequest);

foreach ($request->parts as $part) {        // multipart/form-data
    $disposition = $part->headers->contentDisposition();
    $disposition?->getParam('name')?->value;
    $disposition?->filename();              // null for a plain field
    $part->body->contents();
}
```

A compressed response: the body stays plain in the model.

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

`multipart/byteranges`, `multipart/related` (SOAP with attachments, MTOM) and the other multiparts are read the
same way.

### HTTP/2 and HTTP/3

```php
use UniversalMime\Http\{Http2Reader, Http2Writer, Http3Reader, Http3Writer};

$reader = new Http2Reader();                   // one instance per connection direction
foreach ($reader->feed($bytes) as $received) { // octets after TLS, split anywhere
    $received->streamId;
    $received->message;                        // same model as HTTP/1.1
}
$bytes = (new Http2Writer())->write($request, streamId: 1);

$message = (new Http3Reader())->read($streamId, $streamContents); // complete content of a QUIC stream
$bytes = (new Http3Writer())->write($request);
```

The library handles messages, not the connection: TLS, QUIC, flow control, SETTINGS and PING are left to the
client or server using it.

### PSR-7

With `psr/http-message` and any PSR-17 factories (here `nyholm/psr7`), an HTTP message goes to and from
PSR-7, for a PSR-18 client or a framework:

```php
use Nyholm\Psr7\Factory\Psr17Factory;
use UniversalMime\Psr7\Psr7Converter;

$factory = new Psr17Factory();
$converter = new Psr7Converter($factory, $factory, $factory);

$request = $converter->toPsrRequest($message);    // origin-form target: https://<Host><target> by default
$response = $converter->toPsrResponse($message);
$message = $converter->fromPsr($psrResponse);     // body decoded, parts split
```

A PSR-7 body is the content as sent: compressed when the message says so (`Content-Encoding`), but without
`chunked` framing, which the client adds.

## Email

```php
use UniversalMime\Email\{AttachedFile, Email};

$email = (new Email())
    ->from('"Dupont, Élodie" <elodie@example.com>')
    ->to('bob@example.com')
    ->subject('Meeting moved')
    ->text('Hello')
    ->attach(AttachedFile::fromPath('/reports/12.pdf', 'summary.pdf'));

$raw = UniversalMime::write($email->toMessage());
```

[docs/email.md](docs/email.md) covers the rest: HTML and embedded images, recipients, flowed text
(format=flowed), DKIM signing and verification, S/MIME, PGP, split emails, delivery and read reports,
multilingual emails, archived web pages (MHTML).

## Messages inside a message

`UniversalMime::open($part)` opens the message held in a part or in another message: forwarded email
(`message/rfc822`, `message/global`), delivery report (`message/delivery-status`) or read receipt
(`message/disposition-notification`), `message/cpim`, `message/sip`, `message/sipfrag`, `message/http`.
It returns `null` if the content is not a message.

## Walking a message

`MessageWalker` descends into a message, its parts and the messages they hold, and calls a `MessageVisitor`
at each step. The recursion is thus written once, and it stops at 64 levels. Three visitors are provided:
`JsonVisitor` (structure, body sizes and encodings; body contents with `withContents: true`),
`DotGraphVisitor` (tree for Graphviz) and `DebugVisitor` (indented text).

```php
$visitor = new DotGraphVisitor();
(new MessageWalker())->walk(UniversalMime::parse($mhtml), $visitor);
file_put_contents('tree.dot', $visitor->toDot()); // dot -Tsvg tree.dot > tree.svg
```

For your own needs, extend `AbstractMessageVisitor` and override only the steps you use.

## Encodings

`7bit`, `8bit`, `binary`, `base64`, `quoted-printable`, `uuencode`, `gzip`, `deflate`, `chunked`.
With an unknown encoding (`br`…), the body is returned still encoded, and rewritten as is.

To add one, write a `TransferDecoderInterface` carrying the `#[TransferEncoding('br')]` attribute:

```php
$parser = ParserFactory::message(TransferEncodingRegistry::withDefaults(BrotliDecoder::class));
```

For writing, likewise with `TransferEncoderInterface` and `new MessageWriter(TransferEncoderRegistry::withDefaults(new BrotliEncoder()))`.

## Integration

Every point where an application can plug in its own code has a contract:

| Contract | Role | Provided |
|---|---|---|
| `StreamInterface` | source of the octets read | string, PHP resource |
| `TransferDecoderInterface`, `TransferEncoderInterface` | transfer and content encodings | base64, gzip, chunked… |
| `TxtRecordResolver` | DNS for DKIM keys | `dns_get_record` |
| `MessageSplitterInterface` | splitting a message that is too large | `PartialSplitter`, `MsrpChunker` |
| `MessageReassemblerInterface` | joining the pieces back | `PartialReassembler`, `MsrpReassembler` |
| `LanguageMatcherInterface` | language choice for a multilingual email | RFC 4647 |
| `MultipartReport` (abstract class) | other `multipart/report` reports | delivery and read reports |
| `AttachmentSource` | attached or embedded file | `AttachedFile` (in memory), `StreamedFile` (read when written) |
| `MessageVisitor` | walking a message and its parts | `JsonVisitor`, `DotGraphVisitor`, `DebugVisitor` |

## Limits

- The parts of a `multipart/signed` that was read are rewritten octet for octet, and `$part->raw` gives the
  verified octets.
- Protocol-specific headers (`Via`, `Contact`, `Transport`…) are returned as text.
- The decoded body is held in memory: limit the size upstream for untrusted data. A gzip or deflate body
  stops at 64 MiB once decompressed, with a `SecurityException`; set another ceiling with
  `TransferEncodingRegistry::withDefaults()->withDecoder(new GzipStreamDecoder(maxInflatedSize: …))`,
  passed to `ParserFactory::message()`.
- A body shorter than its `Content-Length` is accepted. A truncated chunked body throws a `ParseException`.
- Without `Content-Length` or `chunked`, an HTTP request and an RTSP message have no body; an HTTP response
  runs to the end of the stream, a SIP message to the end of the datagram. HTTP 1xx, 204 and 304 responses
  never have a body.
- Invalid gzip or deflate data gives an empty body.
- Beyond 32 nested multiparts, a part is kept as is, without being split: the limit protects the call stack.
- Lines read where headers are expected, but holding no valid header, stay at the start of the body.
- A message with no valid header is written as an empty line followed by the body. If that body starts with a
  request or status line, reading it back sees a SIP, RTSP or HTTP request: a leading empty line is tolerated
  (RFC 9112 §2.2, RFC 3261 §7.5).
- RTSP binary data interleaved in the connection (`$`, RFC 7826 §14) is read by `RtspConnectionReader`,
  not by `UniversalMime::parse()`.
- HTTP/1.1 trailers are read only when the message announces them with a `Trailer` header (RFC 9110
  §6.6.2): its body is then read whole, since the trailers come after it; unannounced ones are skipped.
  They are written after the last chunk of a `chunked` message. HTTP/2 and HTTP/3 interim responses
  (103…) are not returned.
- The response to an HTTP `HEAD` or `CONNECT` request cannot be recognised without the request: read it
  with `UniversalMime::parseResponse($stream, 'HEAD')`.

## Development

```sh
composer install
composer check   # PSR-4 autoloading, PER Coding Style 3.0, PHPStan level max, tests
```

Beyond the gate, with PHP 8.3 or later (Infection and PhpBench are installed apart, for instance with
`phive` or as PHARs):

```sh
composer fuzz -- mime 1 60 build/fuzz   # mutation fuzzing: target (mime, address, cpim, dkim, h2, hpack, h3), seed, seconds, findings
composer mutation                       # mutation testing (Infection), score 80.3 % on 2026-12-16
composer bench                          # benchmarks (PhpBench)
```

The CI runs every target of the fuzz for a minute on each push, mutation testing on the lines a pull request
changes, and the benchmarks of a pull request against its base. A weekly run mutates the whole library.
