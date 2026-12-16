# RFC coverage

When the code and an RFC disagree, the RFC is right, except for the deviations listed at the bottom.

## MIME and email

| RFC | Subject | Reading | Writing |
|---|---|---|---|
| 5322 | Headers, folding | yes | yes |
| 5322 §3.4, 6854 | Addresses and groups, obsolete forms | yes | yes |
| 6532 | Raw UTF-8 headers | yes | addresses only, the rest is encoded (2047) |
| 2045 | Content-Type, Content-Transfer-Encoding | yes | yes |
| 2046 | multipart, digest, `message/rfc822` | yes | yes |
| 2046 §5.2.2 | `message/partial` | reassembly | splitting at line ends |
| 2047 | Encoded-words | yes | yes, in base64 |
| 2049 | MIME conformance criteria | appendix A example | – |
| 2183 | Content-Disposition | yes | yes |
| 2231 | Extended parameters, language | yes | yes |
| 2387, 2392 | `multipart/related`, `cid:` | yes | yes |
| 2231 §3 | Split parameters (`name*0`) | yes | in mail, for a value too long to fold; never `boundary` |
| 6838, 6839 | Types and suffixes (`+json`) | yes | yes |
| 2046 §4.1.2, 6657 | Text charset: `us-ascii` by default for `text/plain`, no default elsewhere | octets kept without a charset | `utf-8` always declared |
| 7303 | XML charset: BOM, then `charset`, then declaration, otherwise UTF-8 | yes, declaration corrected to UTF-8 | – |
| 1847 | `multipart/signed` | exact octets kept | octet for octet |
| 3464, 6522 | Delivery reports, `multipart/report` | yes | yes |
| 8098 | Read receipts | yes | yes |
| 6533 | Internationalised reports (`message/global-*`) | yes | yes, as soon as a field is UTF-8 |
| 6532 §3.5 | `message/global`, base64 allowed | yes | yes |
| 3676 | `format=flowed`, `DelSp` | yes (`readableText()`) | yes, `DelSp=no` |
| 2557 | MHTML, `Content-Location` | yes, RFC 3986 §5.2 resolution | yes |
| 8255 | `multipart/multilingual` | translation choice (RFC 4647) | yes (`MultilingualMessage::build()`) |
| 8551 | S/MIME | decryption and verification (openssl) | detached signature and encryption |
| 3156 | PGP/MIME | decryption and verification (gpg) | signing and encryption |
| 6376, 8301 | DKIM, `rsa-sha256` | yes; SHA-1 and partially signed bodies rejected | yes, `relaxed/relaxed` |
| 8463 | DKIM, `ed25519-sha256` | yes | yes |
| 8601 | Authentication results | DKIM result names | `Authentication-Results` header (`AuthenticationResults`) |

## HTTP

| RFC | Subject | Reading | Writing |
|---|---|---|---|
| 9110 | Content-Encoding `gzip`, `deflate` | yes | yes |
| 9112 | HTTP/1.1 messages, `chunked`, Content-Length, §6.3 framing | yes, trailers when announced by `Trailer` | yes |
| 6266 | Extended file name | yes | yes |
| 7578 | `multipart/form-data` | yes | yes |
| 9113 | HTTP/2: messages, trailers, PUSH_PROMISE | yes, without connection management | yes, without PUSH_PROMISE |
| 7541 | HPACK | yes | without dynamic table |
| 9114 | HTTP/3: messages, trailers | yes, PUSH_PROMISE ignored | yes |
| 9204 | QPACK | yes | without dynamic table |
| 8441, 9220 | WebSocket over HTTP/2 and HTTP/3 (`:protocol`) | no | no |
| 9000 | QUIC | no: provided by the caller | no |

## Real time

| RFC | Subject | Reading | Writing |
|---|---|---|---|
| 3261 | SIP messages, compact forms | yes | yes, long forms |
| 3420 | `message/sipfrag` | yes | yes (`UniversalMime::writeSipFragment()`) |
| 3862 | CPIM | yes | yes |
| 4975 | MSRP: framing and chunks | yes | yes |
| 7826 | RTSP (without Content-Length: no body, §18.17), interleaved binary data (§14) | start-line, headers, body, `$` frames | yes |

Protocol-specific headers (`Via`, `Contact`, `Byte-Range`…) are returned as text, without a dedicated model.

## Replayed examples

The tests replay the RFC example messages, as published (`tests/fixtures`): 2049 appendix A, 2183,
2387 §5.1, 2557 §9, 3261 §24, 3420, 3464 appendix E, 3986 §5.4, 4475 (valid and invalid messages),
5322 appendix A, 7578, 7826 appendix A, 8098 §9, 8255 §8, 9112 §3.2 and §6.3. Editorial fixes (stray empty
line, comments slipped between headers) are noted in the test concerned.

## Not handled, and why

| Format | Reason |
|---|---|
| BinHex 4.0 (RFC 1741), AppleSingle and AppleDouble (RFC 1740) | specific to classic Mac OS, no longer produced; the content stays readable as `application/*` |
| `Content-MD5` (RFC 1864) | removed from HTTP (RFC 7231 appendix B) and unused in mail; returned as an ordinary header, not checked |
| Content of `message/external-body` (RFC 2046 §5.2.3) | the part's headers are read, but the referenced content is never fetched: fetching it on a message's say-so would be an open door |
| Header protection in an encrypted or signed message (RFC 9788) | would require rebuilding the visible headers from the protected part; the protected part already reads as a message |
| PEM (RFC 1421 to 1424) | historical, replaced by S/MIME and PGP |
| TNEF (`winmail.dat`) | proprietary format, outside the RFCs |

## Deliberate deviations

- **Folding (5322 §2.2.3)**: the space or tab following a line break becomes a single space, as HTTP and SIP
  want. The RFC asks to keep the original character.
- **Tolerance**: LF line endings, base64 without padding, a missing final delimiter and a body shorter than its
  `Content-Length` are accepted.
- **uuencode** is read and written without being standardised, for old emails.
