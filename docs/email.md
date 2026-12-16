# Emails

Compléments de la section Email du [README](../README.md).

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

`priority(Priority::High)` écrit `X-Priority` et `Importance` (RFC 2156). `returnPath('bounces@example.com')`
change l'adresse des retours d'erreur annoncée au serveur (`envelopeSender()`), sans écrire de header :
`Return-Path` est ajouté à la remise finale (RFC 5321 §4.4).

`answering($message)` range l'email dans la conversation du message reçu. `Email` est immuable : garder
la valeur rendue par chaque méthode.

Les adresses d'un message reçu se lisent avec `AddressList::parse($headers->get('To')->value)->addresses()`.

## Gros fichiers joints

`StreamedFile` lit le fichier sur le disque seulement à l'écriture, et `writeChunks()` rend le message
morceau par morceau, encodé en base64 par blocs : le fichier n'est jamais chargé en entier.

```php
use UniversalMime\Email\StreamedFile;

$email = $email->attach(new StreamedFile('/exports/archive.zip'));
$socket = fopen('php://output', 'w');
foreach (UniversalMime::writeChunks($email->toMessage()) as $chunk) {
    fwrite($socket, $chunk);
}
```

Pour une pièce jointe de 200 Mo : 0,09 s et 4 Mo de mémoire, contre 0,55 s et 717 Mo avec `AttachedFile` et
`write()`. Un message SIP ou HTTP, qui annonce sa longueur avant le corps, sort d'un seul morceau. Signer
(DKIM, S/MIME, PGP) demande le message entier : `write()` le charge alors en mémoire.

## Texte coulant (format=flowed)

`->text($texte, flowed: true)` coupe les longs paragraphes en lignes courtes pour le transport (RFC 3676) ;
le lecteur les recolle. À la lecture, `$message->readableText()` rend les paragraphes recollés, citations
comprises, et se comporte comme `textContents()` pour un texte ordinaire.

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

Un serveur de réception transmet le verdict en aval avec le header `Authentication-Results` (RFC 8601), après
avoir retiré ceux qui portent déjà son nom :

```php
use UniversalMime\Security\AuthenticationResults\AuthenticationResults;

$header = AuthenticationResults::ofDkim('mx.example.org', ...$results)->toHeader();
// mx.example.org; dkim=pass header.d=example.com header.s=sel1
```

D'autres méthodes (`spf`, `dmarc`…) s'ajoutent avec `new AuthenticationResult($methode, $resultat, $raison, $proprietes)`.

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

## Emails découpés

Un email trop gros pour un relais se découpe en `message/partial`, coupés aux fins de ligne. Il doit être en
7bit : les pièces jointes en base64, le texte en quoted-printable, ce que fait `Email`.

```php
use UniversalMime\Reassembly\{PartialReassembler, PartialSplitter};

$fragments = (new PartialSplitter())->split($message, 512 * 1024); // le message seul s'il tient

$reassembler = new PartialReassembler();                           // à l'arrivée, dans n'importe quel ordre
$complete = $reassembler->add($fragment);                          // null tant qu'il manque des morceaux
```

## Avis de remise et de lecture

Un avis de remise (DSN, RFC 3464) ou de lecture (MDN, RFC 8098) est le contenu d'un email ordinaire :

```php
use UniversalMime\Report\{DeliveryStatusNotification, DispositionNotification, RecipientDeliveryStatus};

$dsn = new DeliveryStatusNotification('mx.example.net', [
    new RecipientDeliveryStatus('inconnu@example.org', 'failed', '5.1.1', '550 5.1.1 User unknown'),
], "Votre message n'a pas pu être remis.", $original);   // headers de l'original joints

$mdn = DispositionNotification::answering($original, 'bob@example.org', 'Votre message a été affiché.');

$message = (new Email())->from('postmaster@example.net')->to('alice@example.com')->subject('Échec de remise')
    ->toMessage()->withReplacedContent($dsn->toPart());
```

Une adresse internationalisée fait passer l'avis aux types `message/global-*` (RFC 6533).

## Emails multilingues

Un `multipart/multilingual` (RFC 8255) porte la même lettre en plusieurs langues. `bestFor()` choisit
la traduction d'après les langues préférées (correspondance RFC 4647), sinon la partie sans langue :

```php
use UniversalMime\Email\MultilingualMessage;

$letter = MultilingualMessage::from($message)->bestFor(['fr-BE', 'en'], avoidMachineTranslation: true);
```

Un `LanguageMatcherInterface` passé à `from()` remplace la correspondance RFC 4647 par celle de l'application.

Pour en écrire un : une préface pour les clients qui ne connaissent pas ce type, puis une `Translation` par
langue, la plus probable d'abord, et en dernier une partie sans langue (`zxx`) s'il y en a une :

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

## Pages web archivées (MHTML)

`RelatedDocument` lit et écrit un `multipart/related` dont les ressources sont désignées par `cid:` ou
par `Content-Location` (RFC 2557), comme un fichier `.mht` :

```php
use UniversalMime\Mhtml\RelatedDocument;

$document = RelatedDocument::from($message);
$image = $document->resolve('images/logo.gif');   // URI relative à la page, ou absolue, ou "cid:"

$part = RelatedDocument::build($html, ['img/logo.png' => AttachedFile::fromPath('/site/logo.png')], 'https://site.example/');
file_put_contents('page.mht', "MIME-Version: 1.0\r\n" . UniversalMime::write($part));
```

Avec l'adresse de la page, chaque ressource reçoit une URI absolue, la forme qu'ouvrent les navigateurs.
Une base posée par la page elle-même (`<base href>`) se passe à `resolve()` : le HTML n'est pas analysé.

## Limites

- S/MIME signe avec RSA ou une courbe elliptique et chiffre en AES-256-CBC. Le PGP collé dans un texte
  n'est pas traité.
- DKIM : les réponses du DNS ne sont pas gardées en cache. ARC, SPF et DMARC ne sont pas traités.
- Un email joint (`message/rfc822`) en 8bit ne peut pas être signé : le joindre en `application/octet-stream`.
- S/MIME passe par des fichiers temporaires, lisibles par le seul utilisateur courant puis effacés.
