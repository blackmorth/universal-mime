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
 * L'arbre d'un message en texte indenté : une ligne par élément, deux espaces par niveau.
 */
final class DebugVisitor extends AbstractMessageVisitor
{
    /** @var list<string> */
    private array $lines = [];
    private int $level = 0;

    public function enterMessage(Message $message): void
    {
        $this->line('message ' . $message->contentType()->mime() . ($message->msrpFlag === null ? '' : " (MSRP {$message->msrpFlag})"));
        ++$this->level;
    }

    public function enterPart(Part $part): void
    {
        $this->line('partie ' . $part->contentType()->mime());
        ++$this->level;
    }

    public function visitStartLine(StartLine $startLine): void
    {
        $this->line($startLine->raw);
    }

    public function visitHeader(Header $header): void
    {
        $this->line("{$header->name}: {$header->value}");
    }

    public function visitTrailer(Header $trailer): void
    {
        $this->line("trailer {$trailer->name}: {$trailer->value}");
    }

    public function visitBody(Body $body, Entity $entity): void
    {
        $this->line('corps : ' . BodySummary::of($body, $entity)->describe());
    }

    public function leaveMessage(Message $message): void
    {
        --$this->level;
    }

    public function leavePart(Part $part): void
    {
        --$this->level;
    }

    public function toText(): string
    {
        return implode("\n", $this->lines) . "\n";
    }

    private function line(string $text): void
    {
        $this->lines[] = str_repeat('  ', $this->level) . $text;
    }
}
