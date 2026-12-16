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
 * Opération inverse de MessageStreamParser : les corps du modèle sont décodés, et les
 * headers disent comment les encoder (Content-Encoding, Content-Transfer-Encoding,
 * Transfer-Encoding). Content-Length est toujours recalculé.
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

        $framed = $this->frame($message->startLine, $headers, $body);

        return $this->startLine($message->startLine)
            . $this->headerWriter->write($framed->headers, false, $message->startLine->protocol === 'SIP')
            . "\r\n"
            . $framed->body;
    }

    /**
     * Le corps encodé et ses headers, avant le cadrage propre au protocole.
     */
    public function assemble(Message $message): WrittenEntity
    {
        if ($message->msrpFlag !== null && MsrpByteRange::isFragment($message->headers, $message->msrpFlag)) {
            // Un morceau est déjà encodé : ses headers décrivent le message entier.
            return new WrittenEntity($message->headers, $message->body?->contents() ?? '');
        }

        $entity = $message->parts === []
            ? new WrittenEntity($message->headers, $message->body?->contents() ?? '')
            : $this->multipartWriter->write($message->headers, $message->parts, $message->startLine === null);

        return new WrittenEntity(
            $entity->headers,
            EncodingLayers::ofContent($entity->headers)->encode($entity->body, $this->encoders)
        );
    }

    /**
     * Une partie d'email seule, avec ses headers : c'est la forme que l'on signe ou chiffre.
     */
    /**
     * Le message morceau par morceau : une pièce jointe lue depuis un fichier n'est jamais
     * chargée en entier (voir StreamingWriter).
     *
     * @return iterable<string>
     */
    public function writeChunks(Message $message): iterable
    {
        return (new StreamingWriter($this, $this->multipartWriter, $this->headerWriter))->write($message);
    }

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
     * Un message/sipfrag (RFC 3420 §2) : start-line et headers seulement s'ils sont là,
     * sans MIME-Version. Ligne vide et Content-Length seulement avec un corps (§2, RFC 3261 §7.4).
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
            throw new WriteException('Start-line vide ou contenant un retour à la ligne.');
        }

        return $startLine->raw . "\r\n";
    }

    private function frame(StartLine $startLine, HeaderBag $headers, string $body): WrittenEntity
    {
        if ($headers->has('Transfer-Encoding')) {
            $body = EncodingLayers::ofTransfer($headers)->encode($body, $this->encoders);

            return new WrittenEntity(
                $headers->without('Content-Length'),
                EncodingLayers::isChunked($headers) ? $this->chunk($body) : $body
            );
        }

        // Ces réponses n'ont jamais de corps ; leur Content-Length éventuel décrit autre chose.
        $status = $startLine->statusCode;
        $neverHasBody = $startLine->protocol === 'HTTP'
            && $status !== null
            && ($status < 200 || $status === 204 || $status === 304);
        if ($body === '' && $neverHasBody) {
            return new WrittenEntity($headers, '');
        }

        // SIP : obligatoire sur TCP, même à 0 (RFC 3261 §20.14).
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

        // Changer d'identifiant romprait le lien avec la réponse : c'est à l'appelant de le faire.
        $endLine = "-------{$transactionId}";
        if (str_contains($body, $endLine)) {
            throw new WriteException("Le corps contient l'identifiant de transaction MSRP ; en choisir un autre.");
        }

        return ($body === '' ? '' : "\r\n{$body}\r\n") . "{$endLine}{$flag}\r\n";
    }

    private function chunk(string $body): string
    {
        $chunks = $body === '' ? '' : dechex(\strlen($body)) . "\r\n" . $body . "\r\n";

        return $chunks . "0\r\n\r\n";
    }

    /** RFC 2045 §4 : un email qui a des headers MIME déclare sa version. */
    public function withMimeVersion(HeaderBag $headers): HeaderBag
    {
        $isMime = $headers->has('Content-Type') || $headers->has('Content-Transfer-Encoding');

        return $isMime && !$headers->has('MIME-Version') ? $headers->with('MIME-Version', '1.0') : $headers;
    }
}
