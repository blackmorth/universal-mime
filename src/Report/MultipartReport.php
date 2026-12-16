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
 * Template for multipart/report notifications (RFC 6522): a readable text, fields for
 * machines and, optionally, the original message. Each report only provides its type and
 * its fields; the assembly is shared (template method).
 */
#[RFC([['6522', 'The Multipart/Report Media Type']])]
abstract class MultipartReport
{
    /**
     * @param ?Message $original message concerned, attached to the report
     * @param bool $headersOnly attach only its headers: sending back a large message tells nothing more
     */
    protected function __construct(
        public readonly string $humanText,
        public readonly ?Message $original,
        public readonly bool $headersOnly,
    ) {
    }

    /** "delivery-status" or "disposition-notification" */
    abstract protected function reportType(): string;

    /**
     * Blocks of fields separated by an empty line (RFC 3464 §2.1, RFC 8098 §3.1).
     *
     * @return non-empty-list<list<Header>>
     */
    abstract protected function fieldBlocks(): array;

    /** To set as the content of an email: $message->withReplacedContent($report->toPart()). */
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
     * A UTF-8 field switches to the "global" type (RFC 6533 §6), where UTF-8 is written as
     * is instead of being encoded.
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

    /** RFC 6522 §4, RFC 6533 §6.3 and RFC 6532 §3.7: whole or headers only, "global" if they are UTF-8. */
    private function originalPart(Message $original): Part
    {
        if ($original->startLine !== null) {
            throw new WriteException('A delivery or read report is about an email.');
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
