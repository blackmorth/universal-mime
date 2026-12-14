# Couverture des RFC

En cas de désaccord entre le code et une RFC, c'est la RFC qui a raison, sauf écart listé en bas.

## MIME et email

| RFC | Sujet | Lecture | Écriture |
|---|---|---|---|
| 5322 | Headers, repli | oui | oui |
| 6532 | Headers en UTF-8 brut | oui | adresses seulement, le reste est encodé (2047) |
| 2045 | Content-Type, Content-Transfer-Encoding | oui | oui |
| 2046 | multipart, digest, `message/rfc822` | oui | oui |
| 2046 §5.2.2 | Réassemblage de `message/partial` | non | non |
| 2047 | Encoded-words | oui | oui, en base64 |
| 2049 | Critères de conformité MIME | exemple de l'annexe A | – |
| 2183 | Content-Disposition | oui | oui |
| 2231 | Paramètres étendus, langue | oui | oui |
| 2231 §3 | Paramètres découpés (`nom*0`) | oui | non : une seule valeur, même longue |
| 6838, 6839 | Types et suffixes (`+json`) | oui | oui |
| 1847 | `multipart/signed` | octets exacts gardés, signature non vérifiée | à l'octet près |
| 3462, 3464 | Avis de remise | oui | non |
| 8098 | Avis de lecture | headers | non |
| 8551, 9580 | S/MIME, OpenPGP | corps brut, sans déchiffrement | – |

## HTTP

| RFC | Sujet | Lecture | Écriture |
|---|---|---|---|
| 9110 | Content-Encoding `gzip`, `deflate` | oui | oui |
| 9112 | Messages HTTP/1.1, `chunked`, Content-Length | oui, trailers ignorés | oui, sans trailers |
| 6266 | Nom de fichier étendu | oui | oui |
| 7578 | `multipart/form-data` | oui | oui |
| 9113, 9114 | HTTP/2, HTTP/3 | non (binaire) | non |

## Temps réel

| RFC | Sujet | Lecture | Écriture |
|---|---|---|---|
| 3261 | Messages SIP, formes abrégées | oui | oui, formes longues |
| 3420 | `message/sipfrag` | oui | non |
| 3862 | CPIM | oui | oui |
| 4975 | Cadrage MSRP | oui, sans réassemblage des chunks | oui, sans découpage |
| 7826 | RTSP | start-line, headers, corps | oui |

Les headers propres à un protocole (`Via`, `Contact`, `Byte-Range`…) sont rendus comme du texte, sans
modèle dédié.

## Écarts volontaires

- **Repli (5322 §2.2.3)** : l'espace ou la tabulation qui suit un saut de ligne devient un seul espace,
  comme le veulent HTTP et SIP. La RFC demande de garder le caractère d'origine.
- **Tolérance** : sont acceptés les fins de ligne LF, un base64 sans remplissage, un délimiteur final
  absent et un corps plus court que son `Content-Length`.
- **uuencode** est lu et écrit sans être normalisé, pour d'anciens emails.
