<?php

declare(strict_types=1);

namespace UniversalMime\Reassembly;

use UniversalMime\Attributes\RFC;
use UniversalMime\Exception\ParseException;
use UniversalMime\Model\Header;
use UniversalMime\Model\HeaderBag;
use UniversalMime\Model\Message;
use UniversalMime\Parser\MessageStreamParser;
use UniversalMime\Parser\ParserFactory;
use UniversalMime\Parser\Stream\MemoryStream;

/**
 * Recolle un email envoyé en plusieurs messages "message/partial".
 */
#[RFC([
    ['2046', 'Partial Subtype (section 5.2.2)'],
])]
final class PartialReassembler
{
    private readonly MessageStreamParser $parser;

    /** @var array<string, array<int, Message>> fragments par identifiant puis numéro */
    private array $pending = [];

    /** @var array<string, int> */
    private array $totals = [];

    /** @var array<string, int> octets reçus par identifiant */
    private array $lengths = [];

    public function __construct(
        private readonly int $maxMessageLength = 64 * 1024 * 1024,
        private readonly int $maxFragments = 1000,
        private readonly int $maxPendingMessages = 100,
        ?MessageStreamParser $parser = null,
    ) {
        $this->parser = $parser ?? ParserFactory::message();
    }

    /**
     * Rend le message complet, ou null s'il manque des fragments. Un message qui n'est
     * pas un fragment est rendu tel quel.
     */
    public function add(Message $message): ?Message
    {
        $type = $message->contentType();
        if ($type->mime() !== 'message/partial') {
            return $message;
        }

        $id = $type->getParam('id')->value ?? '';
        $number = $this->positive($type->getParam('number')?->value);
        if ($id === '' || $number === null) {
            throw new ParseException('Fragment message/partial sans "id" ou "number" valide.');
        }

        // Préfixe : PHP convertirait en entier une clé numérique.
        $key = '$' . $id;

        if (!isset($this->pending[$key]) && \count($this->pending) >= $this->maxPendingMessages) {
            throw new ParseException('Trop de messages message/partial incomplets.');
        }

        // Facultatif, sauf sur le dernier fragment.
        $total = $this->positive($type->getParam('total')?->value);
        if ($total !== null) {
            if (($this->totals[$key] ?? $total) !== $total) {
                throw new ParseException('Nombres de fragments contradictoires.');
            }
            $this->totals[$key] = $total;
        }
        if ($number > ($this->totals[$key] ?? $this->maxFragments)) {
            throw new ParseException('Numéro de fragment au-delà du total.');
        }

        // Un fragment reçu deux fois ne compte qu'une fois.
        if (!isset($this->pending[$key][$number])) {
            $this->lengths[$key] = ($this->lengths[$key] ?? 0) + \strlen($message->body?->contents() ?? '');
            if ($this->lengths[$key] > $this->maxMessageLength) {
                $this->forget($key);

                throw new ParseException("Message de plus de {$this->maxMessageLength} octets.");
            }
            $this->pending[$key][$number] = $message;
        }

        if (\count($this->pending[$key]) !== ($this->totals[$key] ?? null)) {
            return null;
        }

        $fragments = $this->pending[$key];
        $this->forget($key);
        ksort($fragments);

        return $this->assemble(array_values($fragments));
    }

    /**
     * Les headers du premier fragment sont ceux du message, sauf ceux qui décrivent le
     * contenu : ceux-là viennent du message enfermé (RFC 2046 §5.2.2.1).
     *
     * @param Message[] $fragments
     */
    private function assemble(array $fragments): Message
    {
        $contents = '';
        foreach ($fragments as $fragment) {
            $contents .= $fragment->body?->contents() ?? '';
        }
        $enclosed = $this->parser->parse(new MemoryStream($contents));

        $headers = new HeaderBag([
            ...array_filter($fragments[0]->headers->headers(), fn (Header $h): bool => !$this->describesContent($h)),
            ...array_filter($enclosed->headers->headers(), $this->describesContent(...)),
        ]);

        return new Message(null, $headers, $enclosed->body, $enclosed->parts);
    }

    private function describesContent(Header $header): bool
    {
        return str_starts_with($header->lowerName(), 'content-')
            || \in_array($header->lowerName(), ['subject', 'message-id', 'encrypted', 'mime-version'], true);
    }

    private function positive(?string $value): ?int
    {
        if ($value === null || !preg_match('/^[1-9]\d{0,8}$/D', $value) || (int) $value > $this->maxFragments) {
            return null;
        }

        return (int) $value;
    }

    private function forget(string $key): void
    {
        unset($this->pending[$key], $this->totals[$key], $this->lengths[$key]);
    }
}
