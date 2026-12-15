<?php

declare(strict_types=1);

namespace UniversalMime\Parser;

use UniversalMime\Attributes\RFC;
use UniversalMime\Encoding\EncodingLayers;
use UniversalMime\Encoding\Transfer\TransferDecoderProvider;
use UniversalMime\Exception\ParseException;
use UniversalMime\Model\Body;
use UniversalMime\Model\HeaderBag;
use UniversalMime\Model\Message;
use UniversalMime\Model\StartLine;
use UniversalMime\Parser\Stream\ChunkedStream;
use UniversalMime\Parser\Stream\LengthLimitedStream;
use UniversalMime\Parser\Stream\StreamInterface;
use UniversalMime\Parser\Stream\StreamReader;
use UniversalMime\Reassembly\MsrpByteRange;
use UniversalMime\Wire\Header\RawHeaderBlock;
use UniversalMime\Wire\Header\RawHeaderLine;

/**
 * Lit un message depuis un flux. Le corps est délimité par Transfer-Encoding ou
 * Content-Length quand il y a une start-line, et va jusqu'à la fin du flux sinon.
 */
#[RFC([
    ['5322', 'Internet Message Format'],
    ['7230', 'HTTP Message Syntax (Start-Line)'],
    ['3261', 'SIP Message Format (Start-Line)'],
])]
final class MessageStreamParser implements MessageParserInterface
{
    public function __construct(
        private readonly StartLineParserInterface $startLineParser,
        private readonly HeaderParserInterface $headerParser,
        private readonly TransferDecoderProvider $decoderProvider,
        private readonly MimeParser $mimeParser
    ) {
    }

    public function parse(StreamInterface $stream): Message
    {
        $startLine = $this->readStartLine($stream);
        if ($startLine?->transactionId !== null) {
            $msrp = new MsrpFraming($stream, $startLine->transactionId);

            $headers = $this->headerParser->parse($msrp->headers);

            if (MsrpByteRange::isFragment($headers, $msrp->flag)) {
                return new Message($startLine, $headers, new Body($msrp->body), [], $msrp->flag);
            }

            return $this->build($startLine, $headers, $msrp->body, $msrp->flag);
        }

        $headers = $this->headerParser->parse($this->readHeaderBlock($stream));

        if ($startLine?->protocol === 'SIP') {
            $headers = SipCompactForms::expand($headers);
        }

        // Un email peut porter un Content-Length (mbox), mais il n'y délimite rien.
        $framed = $startLine === null ? $stream : $this->delimitBody($startLine, $headers, $stream);
        $message = $this->build($startLine, $headers, $framed);

        if ($framed !== $stream && $message->body === null) {
            // L'épilogue et le dernier chunk doivent être lus, sinon ils seraient pris
            // pour le début du message suivant sur une connexion persistante.
            StreamReader::readAll($framed);
        }

        return $message;
    }

    /**
     * Construit le message à partir d'un corps déjà délimité : décode et découpe en parties.
     */
    public function build(
        ?StartLine $startLine,
        HeaderBag $headers,
        StreamInterface $body,
        ?string $msrpFlag = null,
        ?HeaderBag $trailers = null,
    ): Message {
        $decoded = EncodingLayers::ofContent($headers)->decode($body, $this->decoderProvider);

        // Sans boundary, un multipart ne peut pas être découpé : il reste un corps simple.
        $contentType = $headers->contentType();
        if ($contentType?->isMultipart() && $contentType->boundary() !== null) {
            $parts = $this->mimeParser->parse($contentType, $decoded);

            return new Message($startLine, $headers, null, $parts, $msrpFlag, $trailers);
        }

        return new Message($startLine, $headers, new Body($decoded), [], $msrpFlag, $trailers);
    }

    /**
     * Consomme la start-line si le message en a une, sinon laisse le flux intact.
     */
    private function readStartLine(StreamInterface $stream): ?StartLine
    {
        // RFC 9112 §2.2 et RFC 3261 §7.5 : des lignes vides peuvent précéder la start-line.
        // Dans un email, une ligne vide initiale veut dire "aucun header" : il faut la rendre.
        $skipped = '';
        while (($line = $stream->readLine()) !== null && (new RawHeaderLine($line))->isBlank()) {
            $skipped .= $line;
        }

        if ($line !== null) {
            $startLine = $this->startLineParser->parse($line);
            if ($startLine->protocol !== null) {
                return $startLine;
            }
        }

        $consumed = $skipped . $line;
        if ($consumed !== '') {
            $stream->unshift($consumed);
        }

        return null;
    }

    private function readHeaderBlock(StreamInterface $stream): RawHeaderBlock
    {
        $block = new RawHeaderBlock();

        while (!$block->isComplete() && ($line = $stream->readLine()) !== null) {
            $block->addLine(new RawHeaderLine($line));
        }

        return $block;
    }

    private function delimitBody(StartLine $startLine, HeaderBag $headers, StreamInterface $stream): StreamInterface
    {
        // RFC 9112 §6.3 (1) : ces réponses n'ont jamais de corps, quels que soient leurs headers.
        $status = $startLine->statusCode;
        if ($startLine->protocol === 'HTTP' && $status !== null && ($status < 200 || $status === 204 || $status === 304)) {
            return new LengthLimitedStream($stream, 0);
        }

        // RFC 9112 §6.3 : Transfer-Encoding l'emporte sur Content-Length.
        if ($headers->has('Transfer-Encoding')) {
            $framed = EncodingLayers::isChunked($headers) ? new ChunkedStream($stream) : $stream;

            return EncodingLayers::ofTransfer($headers)->decode($framed, $this->decoderProvider);
        }

        $length = $this->contentLength($headers) ?? $this->lengthWhenUndeclared($startLine);

        return $length === null ? $stream : new LengthLimitedStream($stream, $length);
    }

    /**
     * Sans Content-Length, une requête HTTP (RFC 9112 §6.3, 7) et tout message RTSP
     * (RFC 7826 §18.17) n'ont pas de corps : ce qui suit est le message suivant. Une réponse
     * HTTP va jusqu'à la fermeture, un message SIP reçu en UDP jusqu'à la fin du datagramme.
     */
    private function lengthWhenUndeclared(StartLine $startLine): ?int
    {
        return match (true) {
            $startLine->protocol === 'RTSP' => 0,
            $startLine->protocol === 'HTTP' && $startLine->method !== null => 0,
            default => null,
        };
    }

    /**
     * Des longueurs contradictoires sont refusées : en choisir une ouvre la porte au
     * "request smuggling" (RFC 9112 §11.2).
     */
    private function contentLength(HeaderBag $headers): ?int
    {
        $lengths = [];
        foreach ($headers->all('Content-Length') as $header) {
            foreach (explode(',', $header->value) as $length) {
                $length = trim($length);
                if (!preg_match('/^\d{1,18}$/D', $length)) {
                    throw new ParseException('Content-Length invalide.');
                }
                $lengths[(int) $length] = true;
            }
        }

        if (\count($lengths) > 1) {
            throw new ParseException('Plusieurs Content-Length contradictoires.');
        }

        return array_key_first($lengths);
    }
}
