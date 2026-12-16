# Couverture des RFC

En cas de désaccord entre le code et une RFC, c'est la RFC qui a raison, sauf écart listé en bas.

## MIME et email

| RFC | Sujet | Lecture | Écriture |
|---|---|---|---|
| 5322 | Headers, repli | oui | oui |
| 5322 §3.4, 6854 | Adresses et groupes, formes anciennes | oui | oui |
| 6532 | Headers en UTF-8 brut | oui | adresses seulement, le reste est encodé (2047) |
| 2045 | Content-Type, Content-Transfer-Encoding | oui | oui |
| 2046 | multipart, digest, `message/rfc822` | oui | oui |
| 2046 §5.2.2 | `message/partial` | réassemblage | découpage aux fins de ligne |
| 2047 | Encoded-words | oui | oui, en base64 |
| 2049 | Critères de conformité MIME | exemple de l'annexe A | – |
| 2183 | Content-Disposition | oui | oui |
| 2231 | Paramètres étendus, langue | oui | oui |
| 2387, 2392 | `multipart/related`, `cid:` | oui | oui |
| 2231 §3 | Paramètres découpés (`nom*0`) | oui | dans le courrier, pour une valeur trop longue pour le repli ; jamais `boundary` |
| 6838, 6839 | Types et suffixes (`+json`) | oui | oui |
| 2046 §4.1.2, 6657 | Charset du texte : `us-ascii` par défaut pour `text/plain`, aucun défaut ailleurs | octets gardés sans charset | `utf-8` toujours déclaré |
| 7303 | Charset du XML : BOM, puis `charset`, puis déclaration, sinon UTF-8 | oui, déclaration corrigée en UTF-8 | – |
| 1847 | `multipart/signed` | octets exacts gardés | à l'octet près |
| 3464, 6522 | Avis de remise, `multipart/report` | oui | oui |
| 8098 | Avis de lecture | oui | oui |
| 6533 | Avis internationalisés (`message/global-*`) | oui | oui, dès qu'un champ est en UTF-8 |
| 6532 §3.5 | `message/global`, base64 permis | oui | oui |
| 3676 | `format=flowed`, `DelSp` | oui (`readableText()`) | oui, `DelSp=no` |
| 2557 | MHTML, `Content-Location` | oui, résolution RFC 3986 §5.2 | oui |
| 8255 | `multipart/multilingual` | choix de la traduction (RFC 4647) | oui (`MultilingualMessage::build()`) |
| 8551 | S/MIME | déchiffrement et vérification (openssl) | signature détachée et chiffrement |
| 3156 | PGP/MIME | déchiffrement et vérification (gpg) | signature et chiffrement |
| 6376, 8301 | DKIM, `rsa-sha256` | oui ; SHA-1 et corps signé en partie refusés | oui, en `relaxed/relaxed` |
| 8463 | DKIM, `ed25519-sha256` | oui | oui |
| 8601 | Résultats d'authentification | noms des résultats DKIM | header `Authentication-Results` (`AuthenticationResults`) |

## HTTP

| RFC | Sujet | Lecture | Écriture |
|---|---|---|---|
| 9110 | Content-Encoding `gzip`, `deflate` | oui | oui |
| 9112 | Messages HTTP/1.1, `chunked`, Content-Length, cadrage §6.3 | oui, trailers ignorés | oui, sans trailers |
| 6266 | Nom de fichier étendu | oui | oui |
| 7578 | `multipart/form-data` | oui | oui |
| 9113 | HTTP/2 : messages, trailers, PUSH_PROMISE | oui, sans gestion de connexion | oui, sans PUSH_PROMISE |
| 7541 | HPACK | oui | sans table dynamique |
| 9114 | HTTP/3 : messages, trailers | oui, PUSH_PROMISE ignoré | oui |
| 9204 | QPACK | oui | sans table dynamique |
| 8441, 9220 | WebSocket sur HTTP/2 et HTTP/3 (`:protocol`) | non | non |
| 9000 | QUIC | non : fourni par l'appelant | non |

## Temps réel

| RFC | Sujet | Lecture | Écriture |
|---|---|---|---|
| 3261 | Messages SIP, formes abrégées | oui | oui, formes longues |
| 3420 | `message/sipfrag` | oui | oui (`UniversalMime::writeSipFragment()`) |
| 3862 | CPIM | oui | oui |
| 4975 | MSRP : cadrage et chunks | oui | oui |
| 7826 | RTSP (sans Content-Length : pas de corps, §18.17) | start-line, headers, corps | oui |

Les headers propres à un protocole (`Via`, `Contact`, `Byte-Range`…) sont rendus comme du texte, sans
modèle dédié.

## Exemples rejoués

Les tests rejouent les messages d'exemple des RFC, tels que publiés (`tests/fixtures`) : 2049 annexe A,
2183, 2387 §5.1, 2557 §9, 3261 §24, 3420, 3464 annexe E, 3986 §5.4, 4475 (messages valides et invalides),
5322 annexe A, 7578, 7826 annexe A, 8098 §9, 8255 §8, 9112 §3.2 et §6.3. Les retouches éditoriales
(ligne vide égarée, commentaires glissés entre les headers) sont signalées dans le test concerné.

## Non traités, et pourquoi

| Format | Raison |
|---|---|
| BinHex 4.0 (RFC 1741), AppleSingle et AppleDouble (RFC 1740) | propres au Mac OS classique, plus produits ; le contenu reste lisible comme `application/*` |
| `Content-MD5` (RFC 1864) | retiré de HTTP (RFC 7231 annexe B) et sans usage dans le courrier ; rendu comme un header ordinaire, non vérifié |
| Contenu de `message/external-body` (RFC 2046 §5.2.3) | les headers de la partie se lisent, mais le contenu désigné n'est jamais récupéré : aller le chercher sur ordre d'un message serait une porte ouverte |
| Protection des headers dans un message chiffré ou signé (RFC 9788) | demanderait de recomposer les headers visibles d'après la partie protégée ; la partie protégée se lit déjà comme un message |
| PEM (RFC 1421 à 1424) | historique, remplacé par S/MIME et PGP |
| TNEF (`winmail.dat`) | format propriétaire, hors RFC |

## Écarts volontaires

- **Repli (5322 §2.2.3)** : l'espace ou la tabulation qui suit un saut de ligne devient un seul espace,
  comme le veulent HTTP et SIP. La RFC demande de garder le caractère d'origine.
- **Tolérance** : sont acceptés les fins de ligne LF, un base64 sans remplissage, un délimiteur final
  absent et un corps plus court que son `Content-Length`.
- **uuencode** est lu et écrit sans être normalisé, pour d'anciens emails.
