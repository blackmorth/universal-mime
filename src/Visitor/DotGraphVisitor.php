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
 * L'arbre d'un message au format DOT (Graphviz), pour déboguer MHTML, DSN/MDN et multipart
 * imbriqués : un nœud par message ou partie, avec ce qui sert à les relier (Content-ID,
 * Content-Location, nom de fichier) et le résumé du corps. `dot -Tsvg` le dessine.
 */
final class DotGraphVisitor extends AbstractMessageVisitor
{
    /** Headers qui désignent une partie ou un message : le reste alourdirait le dessin. */
    private const SHOWN_HEADERS = ['content-id', 'content-location', 'content-disposition', 'message-id', 'subject', 'start'];
    private const MAX_VALUE_LENGTH = 60;

    /** @var list<string> */
    private array $statements = [];
    /** @var list<array{id: string, lines: list<string>}> nœuds ouverts, le plus profond en dernier */
    private array $open = [];
    private int $nodes = 0;

    public function enterMessage(Message $message): void
    {
        $this->enter('message ' . $message->contentType()->mime(), $this->open === [] ? '' : 'message joint');
    }

    public function enterPart(Part $part): void
    {
        $this->enter($part->contentType()->mime(), '');
    }

    public function visitStartLine(StartLine $startLine): void
    {
        $this->addLine($startLine->raw);
    }

    public function visitHeader(Header $header): void
    {
        if (\in_array($header->lowerName(), self::SHOWN_HEADERS, true)) {
            $this->addLine("{$header->name}: {$header->value}");
        }
    }

    public function visitTrailer(Header $trailer): void
    {
        $this->addLine("trailer {$trailer->name}: {$trailer->value}");
    }

    public function visitBody(Body $body, Entity $entity): void
    {
        $this->addLine('corps : ' . BodySummary::of($body, $entity)->describe());
    }

    public function leaveMessage(Message $message): void
    {
        $this->leave();
    }

    public function leavePart(Part $part): void
    {
        $this->leave();
    }

    public function toDot(): string
    {
        return "digraph message {\n  rankdir=TB;\n  node [shape=box, fontname=\"Helvetica\", fontsize=10];\n"
            . "  edge [fontname=\"Helvetica\", fontsize=8];\n" . implode('', $this->statements) . "}\n";
    }

    private function enter(string $title, string $edgeLabel): void
    {
        $id = 'n' . $this->nodes++;
        if ($this->open !== []) {
            $parent = $this->open[array_key_last($this->open)]['id'];
            $this->statements[] = "  {$parent} -> {$id}" . ($edgeLabel === '' ? '' : " [label=\"{$edgeLabel}\"]") . ";\n";
        }
        $this->open[] = ['id' => $id, 'lines' => [$title]];
    }

    private function addLine(string $line): void
    {
        $this->open[array_key_last($this->open) ?? throw new \LogicException('Aucun nœud ouvert : passer par MessageWalker.')]['lines'][] = $line;
    }

    private function leave(): void
    {
        $node = array_pop($this->open) ?? throw new \LogicException('Aucun nœud ouvert : passer par MessageWalker.');
        // DOT : "\l" termine une ligne alignée à gauche ; guillemets et barres obliques échappés.
        $label = implode('', array_map(
            static fn (string $line): string => addcslashes(mb_strimwidth($line, 0, self::MAX_VALUE_LENGTH, '…', 'UTF-8'), '"\\') . '\l',
            $node['lines']
        ));
        $this->statements[] = "  {$node['id']} [label=\"{$label}\"];\n";
    }
}
