<?php

declare(strict_types=1);

namespace UniversalMime\Http;

use UniversalMime\Attributes\RFC;
use UniversalMime\Http\Compression\QpackEncoder;
use UniversalMime\Model\Message;
use UniversalMime\Writer\MessageWriter;

/**
 * Écrit le contenu d'un flux de requête HTTP/3, à envoyer sur un flux QUIC puis à fermer.
 */
#[RFC([
    ['9114', 'HTTP/3: HTTP Message Framing (section 4.1)'],
])]
final class Http3Writer
{
    private readonly QpackEncoder $qpack;

    public function __construct(private readonly MessageWriter $writer = new MessageWriter())
    {
        $this->qpack = new QpackEncoder();
    }

    public function write(Message $message, string $defaultScheme = 'https'): string
    {
        $outgoing = OutgoingMessage::of($message, $this->writer, $defaultScheme);

        $bytes = (new Http3Frame(Http3Frame::HEADERS, $this->qpack->encode($outgoing->fields)))->toBytes();
        if ($outgoing->body !== '') {
            $bytes .= (new Http3Frame(Http3Frame::DATA, $outgoing->body))->toBytes();
        }
        if ($outgoing->trailers !== []) {
            $bytes .= (new Http3Frame(Http3Frame::HEADERS, $this->qpack->encode($outgoing->trailers)))->toBytes();
        }

        return $bytes;
    }
}
