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
| 2046 §5.2.2 | Réassemblage de `message/partial` | oui | non |
| 2047 | Encoded-words | oui | oui, en base64 |
| 2049 | Critères de conformité MIME | exemple de l'annexe A | – |
| 2183 | Content-Disposition | oui | oui |
| 2231 | Paramètres étendus, langue | oui | oui |
| 2387, 2392 | `multipart/related`, `cid:` | oui | oui |
| 2231 §3 | Paramètres découpés (`nom*0`) | oui | non : une seule valeur, même longue |
| 6838, 6839 | Types et suffixes (`+json`) | oui | oui |
| 1847 | `multipart/signed` | octets exacts gardés | à l'octet près |
| 3462, 3464 | Avis de remise | oui | non |
| 8098 | Avis de lecture | headers | non |
| 8551 | S/MIME | déchiffrement et vérification (openssl) | signature détachée et chiffrement |
| 3156 | PGP/MIME | déchiffrement et vérification (gpg) | signature et chiffrement |
| 6376, 8301 | DKIM, `rsa-sha256` | oui ; SHA-1 et corps signé en partie refusés | oui, en `relaxed/relaxed` |
| 8463 | DKIM, `ed25519-sha256` | oui | oui |
| 8601 | Résultats d'authentification | noms des résultats DKIM | pas de header `Authentication-Results` |

## HTTP

| RFC | Sujet | Lecture | Écriture |
|---|---|---|---|
| 9110 | Content-Encoding `gzip`, `deflate` | oui | oui |
| 9112 | Messages HTTP/1.1, `chunked`, Content-Length | oui, trailers ignorés | oui, sans trailers |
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
| 3420 | `message/sipfrag` | oui | non |
| 3862 | CPIM | oui | oui |
| 4975 | MSRP : cadrage et chunks | oui | oui |
| 7826 | RTSP | start-line, headers, corps | oui |

Les headers propres à un protocole (`Via`, `Contact`, `Byte-Range`…) sont rendus comme du texte, sans
modèle dédié.

## Écarts volontaires

- **Repli (5322 §2.2.3)** : l'espace ou la tabulation qui suit un saut de ligne devient un seul espace,
  comme le veulent HTTP et SIP. La RFC demande de garder le caractère d'origine.
- **Tolérance** : sont acceptés les fins de ligne LF, un base64 sans remplissage, un délimiteur final
  absent et un corps plus court que son `Content-Length`.
- **uuencode** est lu et écrit sans être normalisé, pour d'anciens emails.
