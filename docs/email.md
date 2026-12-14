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

Un email coupé en plusieurs `message/partial` se réassemble morceau par morceau, dans n'importe quel ordre :

```php
use UniversalMime\Reassembly\PartialReassembler;

$reassembler = new PartialReassembler();
$complete = $reassembler->add($message); // null tant qu'il manque des morceaux
```

## Limites

- S/MIME signe avec RSA ou une courbe elliptique et chiffre en AES-256-CBC. Le PGP collé dans un texte
  n'est pas traité.
- DKIM : les réponses du DNS ne sont pas gardées en cache. ARC, SPF et DMARC ne sont pas traités.
- Un email joint (`message/rfc822`) en 8bit ne peut pas être signé : le joindre en `application/octet-stream`.
- S/MIME passe par des fichiers temporaires, lisibles par le seul utilisateur courant puis effacés.
