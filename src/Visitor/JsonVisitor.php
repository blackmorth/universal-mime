<?php

declare(strict_types=1);

namespace UniversalMime\Visitor;

use UniversalMime\Model\Entity;
use UniversalMime\Model\Body;
use UniversalMime\Model\Header;
use UniversalMime\Model\Message;
use UniversalMime\Model\Part;
use UniversalMime\Model\StartLine;

/**
 * Structure d'un message en JSON : start-line, headers, type, arbre des parties, taille et
 * encodages des corps, trailers, message joint. Sans le contenu des corps, sauf demande.
 *
 * @phpstan-type Node array<string, mixed>
 */
final class JsonVisitor extends AbstractMessageVisitor
{
    /** @var list<JsonNode> les nœuds ouverts, le plus profond en dernier */
    private array $open = [];
    private ?JsonNode $root = null;

    /**
     * @param bool $withContents ajouter le contenu décodé des corps (base64 s'il n'est pas en UTF-8)
     */
    public function __construct(private readonly bool $withContents = false)
    {
    }

    public function enterMessage(Message $message): void
    {
        $this->open[] = new JsonNode('message', $message->contentType()->mime(), $message->msrpFlag);
    }

    public function enterPart(Part $part): void
    {
        $this->open[] = new JsonNode('part', $part->contentType()->mime());
    }

    public function visitStartLine(StartLine $startLine): void
    {
        $this->current()->startLine = array_filter(
            ['raw' => $startLine->raw, 'protocol' => $startLine->protocol, 'version' => $startLine->version, 'method' => $startLine->method,
                'target' => $startLine->target, 'status_code' => $startLine->statusCode, 'reason' => $startLine->reasonPhrase],
            static fn (string|int|null $value): bool => $value !== null
        );
    }

    public function visitHeader(Header $header): void
    {
        $this->current()->headers[] = ['name' => $header->name, 'value' => $header->value];
    }

    public function visitTrailer(Header $trailer): void
    {
        $this->current()->trailers[] = ['name' => $trailer->name, 'value' => $trailer->value];
    }

    public function visitBody(Body $body, Entity $entity): void
    {
        $summary = BodySummary::of($body, $entity);
        $node = ['size' => $summary->size, 'encodings' => $summary->encodings];
        if ($this->withContents) {
            $contents = $body->contents();
            $node += preg_match('//u', $contents) ? ['content' => $contents] : ['content_base64' => base64_encode($contents)];
        }
        $this->current()->body = $node;
    }

    public function leaveMessage(Message $message): void
    {
        $parent = $this->close();
        if ($parent !== null) {
            $parent->message = $this->root;
        }
    }

    public function leavePart(Part $part): void
    {
        $parent = $this->close();
        if ($parent !== null && $this->root !== null) {
            $parent->parts[] = $this->root;
        }
    }

    /**
     * @return ?array<string, mixed> le dernier message parcouru
     */
    public function toArray(): ?array
    {
        return $this->open === [] ? $this->root?->toArray() : null;
    }

    public function toJson(int $flags = JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE): string
    {
        return json_encode($this->toArray(), $flags | JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    private function current(): JsonNode
    {
        return $this->open[array_key_last($this->open)] ?? throw new \LogicException('Aucun message ouvert : passer par MessageWalker.');
    }

    /**
     * Ferme le nœud courant, gardé dans $root, et rend son parent (null à la racine).
     */
    private function close(): ?JsonNode
    {
        $this->root = array_pop($this->open);

        return $this->open === [] ? null : $this->open[array_key_last($this->open)];
    }
}
