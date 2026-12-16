<?php

declare(strict_types=1);

namespace UniversalMime\Email;

use UniversalMime\Attributes\RFC;
use UniversalMime\Exception\WriteException;
use UniversalMime\Model\ContentType;
use UniversalMime\Model\Header;
use UniversalMime\Model\HeaderBag;
use UniversalMime\Model\Message;
use UniversalMime\Model\Part;

/**
 * Compose un email à envoyer. Immuable : chaque méthode rend une nouvelle instance.
 */
#[RFC([
    ['5322', 'Internet Message Format (Field Definitions, section 3.6)'],
    ['2046', 'multipart/mixed and multipart/alternative'],
    ['2387', 'multipart/related'],
    ['2392', 'Content-ID and Message-ID URLs'],
])]
final class Email
{
    /** Écrits par les méthodes de cette classe, ou par MessageWriter. */
    private const MANAGED_HEADERS = [
        'from', 'sender', 'reply-to', 'to', 'cc', 'bcc', 'subject', 'date', 'message-id',
        'in-reply-to', 'references', 'mime-version',
    ];

    private AddressList $from;
    private ?Address $sender = null;
    private ?Address $returnPath = null;
    private ?Priority $priority = null;
    private AddressList $replyTo;
    private AddressList $to;
    private AddressList $cc;
    private AddressList $bcc;
    private string $subject = '';
    private ?\DateTimeInterface $date = null;
    private ?string $messageId = null;
    private ?string $inReplyTo = null;
    private ?string $references = null;
    private ?string $text = null;
    private bool $flowedText = false;
    private ?string $html = null;

    /** @var list<AttachmentSource> */
    private array $attachments = [];

    /** @var list<AttachmentSource> */
    private array $embedded = [];

    /** @var list<Header> */
    private array $extraHeaders = [];

    public function __construct()
    {
        $this->from = $this->replyTo = $this->to = $this->cc = $this->bcc = new AddressList();
    }

    public function from(Address|AddressGroup|string ...$addresses): self
    {
        return $this->changed(static fn (self $email) => $email->from = AddressList::of(...$addresses));
    }

    /**
     * Personne qui envoie vraiment, quand ce n'est pas l'auteur. Obligatoire s'il y a
     * plusieurs auteurs (RFC 5322 §3.6.2).
     */
    public function sender(Address|string $sender): self
    {
        $address = \is_string($sender) ? Address::parse($sender) : $sender;

        return $this->changed(static fn (self $email) => $email->sender = $address);
    }

    public function replyTo(Address|AddressGroup|string ...$addresses): self
    {
        return $this->changed(static fn (self $email) => $email->replyTo = AddressList::of(...$addresses));
    }

    /**
     * Comme cc() et bcc(), s'ajoute aux destinataires déjà donnés.
     */
    public function to(Address|AddressGroup|string ...$addresses): self
    {
        return $this->changed(static fn (self $email) => $email->to = $email->to->with(AddressList::of(...$addresses)));
    }

    public function cc(Address|AddressGroup|string ...$addresses): self
    {
        return $this->changed(static fn (self $email) => $email->cc = $email->cc->with(AddressList::of(...$addresses)));
    }

    /**
     * Copie cachée : présente dans recipients(), jamais dans le message.
     */
    public function bcc(Address|AddressGroup|string ...$addresses): self
    {
        return $this->changed(static fn (self $email) => $email->bcc = $email->bcc->with(AddressList::of(...$addresses)));
    }

    /**
     * Adresse où reviennent les erreurs de remise : l'expéditeur annoncé au serveur SMTP
     * (envelopeSender()). Aucun header n'est écrit : Return-Path est ajouté à la remise
     * finale (RFC 5321 §4.4).
     */
    public function returnPath(Address|string $address): self
    {
        $address = $address instanceof Address ? $address : Address::parse($address);

        return $this->changed(static fn (self $email) => $email->returnPath = $address);
    }

    public function priority(Priority $priority): self
    {
        return $this->changed(static fn (self $email) => $email->priority = $priority);
    }

    public function subject(string $subject): self
    {
        return $this->changed(static fn (self $email) => $email->subject = $subject);
    }

    /**
     * Par défaut, l'heure de toMessage().
     */
    public function date(\DateTimeInterface $date): self
    {
        return $this->changed(static fn (self $email) => $email->date = $date);
    }

    /**
     * @param string $messageId sans les chevrons ; tiré au hasard par défaut
     */
    public function messageId(string $messageId): self
    {
        if (!preg_match('/^[^\s<>@]+@[^\s<>@]+$/D', $messageId)) {
            throw new WriteException('Message-ID invalide.');
        }

        return $this->changed(static fn (self $email) => $email->messageId = "<{$messageId}>");
    }

    /**
     * Range l'email dans la même conversation que le message auquel il répond. Les
     * destinataires et le sujet restent à donner.
     */
    public function answering(Message $original): self
    {
        $originalId = $original->headers->get('Message-ID')?->value;
        if ($originalId === null) {
            return $this;
        }

        // RFC 5322 §3.6.4 : à défaut de References, un In-Reply-To d'un seul identifiant en tient lieu.
        $previous = $original->headers->get('References')?->value;
        if ($previous === null) {
            $inReplyTo = $original->headers->get('In-Reply-To')->value ?? '';
            $previous = substr_count($inReplyTo, '<') === 1 ? $inReplyTo : '';
        }

        return $this->changed(static function (self $email) use ($originalId, $previous): void {
            $email->inReplyTo = $originalId;
            $email->references = trim("{$previous} {$originalId}");
        });
    }

    /**
     * @param bool $flowed envoie le texte en format=flowed (RFC 3676) : les longs paragraphes
     *                     sont coupés pour le transport et recollés à l'affichage
     */
    public function text(string $text, bool $flowed = false): self
    {
        return $this->changed(static function (self $email) use ($text, $flowed): void {
            $email->text = $text;
            $email->flowedText = $flowed;
        });
    }

    /**
     * @param string $html une image jointe par embed() s'y désigne par "cid:" et son nom
     */
    public function html(string $html): self
    {
        return $this->changed(static fn (self $email) => $email->html = $html);
    }

    public function attach(AttachmentSource $file): self
    {
        return $this->changed(static fn (self $email) => $email->attachments[] = $file);
    }

    /**
     * Joint une image affichée par le HTML : <img src="cid:logo.png"> pour un fichier nommé logo.png.
     */
    public function embed(AttachmentSource $file): self
    {
        foreach ($this->embedded as $other) {
            if ($other->fileName() === $file->fileName()) {
                throw new WriteException("Deux fichiers intégrés portent le nom {$file->fileName()}.");
            }
        }

        return $this->changed(static fn (self $email) => $email->embedded[] = $file);
    }

    /**
     * Ajoute un header sans méthode dédiée : List-Unsubscribe, Auto-Submitted, X-…
     */
    public function header(string $name, string $value): self
    {
        $lowerName = strtolower($name);
        if (\in_array($lowerName, self::MANAGED_HEADERS, true) || str_starts_with($lowerName, 'content-')) {
            throw new WriteException("Le header {$name} est géré par la classe Email.");
        }

        return $this->changed(static fn (self $email) => $email->extraHeaders[] = new Header($name, $value));
    }

    /**
     * Expéditeur à annoncer au serveur SMTP : returnPath(), sinon Sender, sinon le premier From.
     */
    public function envelopeSender(): Address
    {
        return $this->returnPath ?? $this->sender ?? $this->from->addresses()[0]
            ?? throw new WriteException('L\'email n\'a pas d\'expéditeur.');
    }

    /**
     * Destinataires à annoncer au serveur SMTP, copies cachées comprises et sans doublon.
     *
     * @return list<Address>
     */
    public function recipients(): array
    {
        $recipients = [];
        foreach ([$this->to, $this->cc, $this->bcc] as $list) {
            foreach ($list->addresses() as $address) {
                // Seul le domaine ignore la casse (RFC 5321 §2.4).
                $recipients[$address->localPart() . '@' . strtolower($address->domain())] ??= $address;
            }
        }

        return array_values($recipients);
    }

    /**
     * Sans date() ni messageId(), chaque appel donne une nouvelle date et un nouvel
     * identifiant : garder le résultat pour le renvoyer à l'identique.
     */
    public function toMessage(): Message
    {
        $sender = $this->envelopeSender();
        if ($this->sender === null && \count($this->from->addresses()) > 1) {
            throw new WriteException('Avec plusieurs auteurs, sender() est obligatoire.');
        }
        if ($this->recipients() === []) {
            throw new WriteException('L\'email n\'a pas de destinataire.');
        }

        $headers = [
            new Header('Date', ($this->date ?? new \DateTimeImmutable())->format(\DateTimeInterface::RFC2822)),
            new Header('Message-ID', $this->messageId ?? '<' . $this->uniqueId($sender) . '>'),
            new Header('From', $this->from->toHeaderValue()),
        ];
        $optional = [
            'Sender' => $this->sender?->toHeaderValue() ?? '',
            'Reply-To' => $this->replyTo->toHeaderValue(),
            'To' => $this->to->toHeaderValue(),
            'Cc' => $this->cc->toHeaderValue(),
            'Subject' => $this->subject,
            'In-Reply-To' => $this->inReplyTo ?? '',
            'References' => $this->references ?? '',
            'X-Priority' => $this->priority?->xPriority() ?? '',
            'Importance' => $this->priority?->importance() ?? '',
        ];
        foreach ($optional as $name => $value) {
            if ($value !== '') {
                $headers[] = new Header($name, $value);
            }
        }

        return Message::withContent(null, new HeaderBag([...$headers, ...$this->extraHeaders]), $this->content($sender));
    }

    private function content(Address $sender): Part
    {
        $attachments = array_map(static fn (AttachmentSource $file): Part => $file->asAttachment(), $this->attachments);

        $bodies = [];
        if ($this->text !== null || $this->html === null) {
            $bodies[] = Part::text($this->text ?? '', 'plain', $this->flowedText);
        }
        if ($this->html !== null) {
            $bodies[] = $this->htmlWithImages($this->html, $sender);
        } else {
            // Rien ne les affiche : elles deviennent des pièces jointes ordinaires.
            foreach ($this->embedded as $file) {
                $attachments[] = $file->asAttachment();
            }
        }

        $body = \count($bodies) === 1 ? $bodies[0] : Part::multipart('alternative', ...$bodies);
        if ($attachments === []) {
            return $body;
        }

        return $this->text === null && $this->html === null
            ? Part::multipart('mixed', ...$attachments)
            : Part::multipart('mixed', $body, ...$attachments);
    }

    private function htmlWithImages(string $html, Address $sender): Part
    {
        if ($this->embedded === []) {
            return Part::text($html, 'html');
        }

        $contentIds = [];
        $images = [];
        foreach ($this->embedded as $file) {
            $contentId = $this->uniqueId($sender);
            $images[] = $file->asInline($contentId);
            $contentIds["cid:{$file->fileName()}"] = $contentIds['cid:' . rawurlencode($file->fileName())] = "cid:{$contentId}";
        }

        // Le guillemet, l'espace… qui suit évite de confondre "a.png" et "a.png.jpg".
        $names = implode('|', array_map(static fn (string $name): string => preg_quote($name, '/'), array_keys($contentIds)));
        $html = preg_replace_callback(
            "/(?:{$names})(?=[\"'\\s)<>&]|\$)/D",
            static fn (array $match): string => $contentIds[$match[0]],
            $html
        ) ?? $html;

        $related = Part::multipart('related', Part::text($html, 'html'), ...$images);
        // RFC 2387 §3.1 : le type de la partie principale est obligatoire.
        $contentType = (new ContentType('multipart', 'related'))->withParam('type', 'text/html');

        return new Part(
            $related->headers->with('Content-Type', $contentType->toHeaderValue()),
            $related->body,
            $related->children
        );
    }

    private function uniqueId(Address $sender): string
    {
        $domain = substr($sender->toWire(), (int) strrpos($sender->toWire(), '@') + 1);

        return bin2hex(random_bytes(16)) . '@' . $domain;
    }

    /**
     * @param callable(self): mixed $change
     */
    private function changed(callable $change): self
    {
        $email = clone $this;
        $change($email);

        return $email;
    }
}
