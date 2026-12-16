<?php

declare(strict_types=1);

namespace UniversalMime\Writer;

use UniversalMime\Attributes\RFC;
use UniversalMime\Encoding\EncodingLayers;
use UniversalMime\Encoding\Transfer\TransferEncoderRegistry;
use UniversalMime\Exception\WriteException;
use UniversalMime\Model\CpimMessage;
use UniversalMime\Model\HeaderBag;
use UniversalMime\Model\Message;
use UniversalMime\Model\Part;
use UniversalMime\Model\StartLine;
use UniversalMime\Reassembly\MsrpByteRange;

/**
 * Inverse of MessageStreamParser: the model's bodies are decoded, and the
 * headers say how to encode them (Content-Encoding, Content-Transfer-Encoding,
 * Transfer-Encoding). Content-Length is always recomputed.
 */
#[RFC([
    ['5322', 'Internet Message Format'],
    ['2045', 'MIME Message Format'],
    ['9112', 'HTTP/1.1 Message Format'],
    ['3261', 'SIP Message Format'],
])]
final class MessageWriter
{
    private readonly HeaderWriter $headerWriter;
    private readonly MultipartWriter $multipartWriter;
    private readonly TransferEncoderRegistry $encoders;

    public function __construct(?TransferEncoderRegistry $encoders = null)
    {
        $this->encoders = $encoders ?? TransferEncoderRegistry::withDefaults();
        $this->headerWriter = new HeaderWriter();
        $this->multipartWriter = new MultipartWriter($this->headerWriter, $this->encoders);
    }

    public function write(Message $message): string
    {
        $entity = $this->assemble($message);
        $headers = $entity->headers;
        $body = $entity->body;

        if ($message->startLine === null) {
            return $this->headerWriter->write($this->withMimeVersion($headers), true) . "\r\n" . $body;
        }

        if ($message->startLine->transactionId !== null) {
            return $this->startLine($message->startLine)
                . $this->headerWriter->write($headers, false)
                . $this->msrpEnd($message->startLine->transactionId, $body, $message->msrpFlag ?? '$');
        }

        $framed = $this->frame($message->startLine, $headers, $body, $message->trailers);

        return $this->startLine($message->startLine)
            . $this->headerWriter->write($framed->headers, false, $message->startLine->protocol === 'SIP')
            . "\r\n"
            . $framed->body;
    }

    /**
     * The encoded body and its headers, before the protocol's own framing.
     */
    public function assemble(Message $message): WrittenEntity
    {
        if ($message->msrpFlag !== null && MsrpByteRange::isFragment($message->headers, $message->msrpFlag)) {
            // A piece is already encoded: its headers describe the whole message.
            return new WrittenEntity($message->headers, $message->body?->contents() ?? '');
        }

        $entity = $message->parts === []
            ? new WrittenEntity($message->headers, $message->body?->contents() ?? '')
            : $this->multipartWriter->write($message->headers, $message->parts, $message->startLine === null);

        return new WrittenEntity(
            $entity->headers,
            EncodingLayers::ofContent($entity->headers)->encode($entity->body, $this->encoders),
        );
    }

    /**
     * The message piece by piece: an attachment read from a file is never
     * loaded whole (see StreamingWriter).
     *
     * @return iterable<string>
     */
    public function writeChunks(Message $message): iterable
    {
        return (new StreamingWriter($this, $this->multipartWriter, $this->headerWriter))->write($message);
    }

    /**
     * A lone email part, with its headers: the form that gets signed or encrypted.
     */
    public function writePart(Part $part): string
    {
        return $this->multipartWriter->writePart($part, true);
    }

    public function writeCpim(CpimMessage $message): string
    {
        return $this->headerWriter->write($message->headers, false)
            . "\r\n"
            . $this->multipartWriter->writePart($message->content, false);
    }

    /**
     * A message/sipfrag (RFC 3420 §2): start-line and headers only if present,
     * without MIME-Version. Empty line and Content-Length only with a body (§2, RFC 3261 §7.4).
     */
    public function writeSipFragment(Message $fragment): string
    {
        $entity = $this->assemble($fragment);
        $hasBody = $entity->body !== '';
        $headers = $hasBody ? $entity->headers->with('Content-Length', (string) \strlen($entity->body)) : $entity->headers;

        return ($fragment->startLine === null ? '' : $this->startLine($fragment->startLine))
            . $this->headerWriter->write($headers, false, true)
            . ($hasBody ? "\r\n" . $entity->body : '');
    }

    private function startLine(StartLine $startLine): string
    {
        if ($startLine->raw === '' || preg_match('/[\r\n\x00]/', $startLine->raw)) {
            throw new WriteException('Empty start-line or one containing a line break.');
        }

        return $startLine->raw . "\r\n";
    }

    /**
     * @param ?HeaderBag $trailers sent only with chunked framing, the only one that carries them in HTTP/1.1
     */
    private function frame(StartLine $startLine, HeaderBag $headers, string $body, ?HeaderBag $trailers): WrittenEntity
    {
        if ($headers->has('Transfer-Encoding')) {
            $body = EncodingLayers::ofTransfer($headers)->encode($body, $this->encoders);

            return new WrittenEntity(
                $headers->without('Content-Length'),
                EncodingLayers::isChunked($headers) ? $this->chunk($body, $trailers) : $body,
            );
        }

        // These responses never have a body; any Content-Length they carry describes something else.
        $status = $startLine->statusCode;
        $neverHasBody = $startLine->protocol === 'HTTP'
            && $status !== null
            && ($status < 200 || $status === 204 || $status === 304);
        if ($body === '' && $neverHasBody) {
            return new WrittenEntity($headers, '');
        }

        // SIP: mandatory over TCP, even at 0 (RFC 3261 §20.14).
        if ($body !== '' || $startLine->protocol === 'SIP' || $headers->has('Content-Length')) {
            $headers = $headers->with('Content-Length', (string) \strlen($body));
        }

        return new WrittenEntity($headers, $body);
    }

    private function msrpEnd(string $transactionId, string $body, string $flag): string
    {
        if (!\in_array($flag, ['$', '+', '#'], true)) {
            throw new WriteException('Drapeau de fin MSRP invalide.');
        }

        // Changing the identifier would break the link with the response: that is up to the caller.
        $endLine = "-------{$transactionId}";
        if (str_contains($body, $endLine)) {
            throw new WriteException('The body contains the MSRP transaction identifier; choose another one.');
        }

        return ($body === '' ? '' : "\r\n{$body}\r\n") . "{$endLine}{$flag}\r\n";
    }

    private function chunk(string $body, ?HeaderBag $trailers): string
    {
        $chunks = $body === '' ? '' : dechex(\strlen($body)) . "\r\n" . $body . "\r\n";
        $trailerSection = $trailers === null ? '' : $this->headerWriter->write($trailers, false);

        return $chunks . "0\r\n" . $trailerSection . "\r\n";
    }

    /** RFC 2045 §4: an email with MIME headers declares its version. */
    public function withMimeVersion(HeaderBag $headers): HeaderBag
    {
        $isMime = $headers->has('Content-Type') || $headers->has('Content-Transfer-Encoding');

        return $isMime && !$headers->has('MIME-Version') ? $headers->with('MIME-Version', '1.0') : $headers;
    }
}
