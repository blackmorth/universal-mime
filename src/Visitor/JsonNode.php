<?php

declare(strict_types=1);

namespace UniversalMime\Visitor;

/**
 * Un message ou une partie en cours de construction par JsonVisitor.
 *
 * @internal
 */
final class JsonNode
{
    /** @var ?array<string, string|int> */
    public ?array $startLine = null;
    /** @var list<array{name: string, value: string}> */
    public array $headers = [];
    /** @var ?array<string, mixed> */
    public ?array $body = null;
    /** @var list<self> */
    public array $parts = [];
    /** @var list<array{name: string, value: string}> */
    public array $trailers = [];
    public ?self $message = null;

    public function __construct(
        public readonly string $type,
        public readonly string $contentType,
        public readonly ?string $msrpFlag = null,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $node = ['type' => $this->type];
        if ($this->type === 'message') {
            $node += ['start_line' => $this->startLine];
        }
        $node += ['headers' => $this->headers, 'content_type' => $this->contentType, 'body' => $this->body,
            'parts' => array_map(static fn (self $part): array => $part->toArray(), $this->parts)];
        if ($this->type === 'message') {
            $node += ['trailers' => $this->trailers, 'msrp_flag' => $this->msrpFlag];
        }

        return $node + ['message' => $this->message?->toArray()];
    }
}
