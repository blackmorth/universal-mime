<?php

declare(strict_types=1);

namespace UniversalMime\Report;

use UniversalMime\Attributes\RFC;
use UniversalMime\Exception\WriteException;
use UniversalMime\Model\Body;
use UniversalMime\Model\Header;
use UniversalMime\Model\HeaderBag;
use UniversalMime\Model\Message;
use UniversalMime\Model\Part;
use UniversalMime\Wire\Octets;
use UniversalMime\Writer\HeaderWriter;
use UniversalMime\Writer\MessageWriter;

/**
 * Patron des avis multipart/report (RFC 6522) : un texte lisible, des champs pour les
 * machines et, en option, le message d'origine. Chaque avis ne fournit que son type et
 * ses champs ; l'assemblage est commun (méthode patron).
 */
#[RFC([['6522', 'The Multipart/Report Media Type']])]
abstract class MultipartReport
{
    /**
     * @param ?Message $original message concerné, joint à l'avis
     * @param bool $headersOnly ne joindre que ses headers : renvoyer un gros message n'apprend rien de plus
     */
    protected function __construct(
        public readonly string $humanText,
        public readonly ?Message $original,
        public readonly bool $headersOnly,
    ) {
    }

    /** "delivery-status" ou "disposition-notification" */
    abstract protected function reportType(): string;

    /**
     * Blocs de champs séparés par une ligne vide (RFC 3464 §2.1, RFC 8098 §3.1).
     *
     * @return non-empty-list<list<Header>>
     */
    abstract protected function fieldBlocks(): array;

    /** À poser comme contenu d'un email : $message->withReplacedContent($report->toPart()). */
    final public function toPart(): Part
    {
        $children = [Part::text($this->humanText), $this->machineReadable()];
        if ($this->original !== null) {
            $children[] = $this->originalPart($this->original);
        }

        return new Part(
            new HeaderBag([new Header('Content-Type', "multipart/report; report-type={$this->reportType()}")]),
            Body::fromString(''),
            $children
        );
    }

    /**
     * Un champ en UTF-8 fait passer au type "global" (RFC 6533 §6), où l'UTF-8 s'écrit tel
     * quel au lieu d'être encodé.
     */
    private function machineReadable(): Part
    {
        $blocks = $this->fieldBlocks();
        $global = false;
        foreach (array_merge(...$blocks) as $field) {
            $global = $global || Octets::hasEightBit($field->value);
        }
        $writer = new HeaderWriter();
        $body = implode("\r\n", array_map(static fn (array $fields): string => $writer->write(new HeaderBag($fields), !$global), $blocks));

        return self::part($global ? "message/global-{$this->reportType()}" : "message/{$this->reportType()}", $body);
    }

    /** RFC 6522 §4, RFC 6533 §6.3 et RFC 6532 §3.7 : entier ou réduit à ses headers, "global" s'ils sont en UTF-8. */
    private function originalPart(Message $original): Part
    {
        if ($original->startLine !== null) {
            throw new WriteException('Un avis de remise ou de lecture porte sur un email.');
        }
        $written = (new MessageWriter())->write($original);
        $headerBlock = substr($written, 0, (int) strpos($written, "\r\n\r\n") + 2);
        $global = Octets::hasEightBit($headerBlock);

        return match (true) {
            $this->headersOnly => self::part($global ? 'message/global-headers' : 'text/rfc822-headers', $headerBlock),
            default => self::part($global ? 'message/global' : 'message/rfc822', $written),
        };
    }

    private static function part(string $type, string $contents): Part
    {
        $headers = [new Header('Content-Type', $type)];
        if (Octets::hasEightBit($contents)) {
            $headers[] = new Header('Content-Transfer-Encoding', '8bit');
        }

        return new Part(new HeaderBag($headers), Body::fromString($contents));
    }
}
