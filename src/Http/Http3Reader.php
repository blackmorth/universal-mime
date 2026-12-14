<?php

declare(strict_types=1);

namespace UniversalMime\Http;

use UniversalMime\Attributes\RFC;
use UniversalMime\Exception\ParseException;
use UniversalMime\Http\Compression\QpackDecoder;
use UniversalMime\Model\Message;
use UniversalMime\Parser\MessageStreamParser;
use UniversalMime\Parser\ParserFactory;

/**
 * Lit les messages HTTP/3. Le transport QUIC et son chiffrement restent à l'appelant, qui
 * fournit le contenu de chaque flux. Une instance par sens de connexion.
 */
#[RFC([
    ['9114', 'HTTP/3'],
])]
final class Http3Reader
{
    private readonly MessageStreamParser $parser;

    /**
     * @param QpackDecoder $qpack à garder pour lui donner le flux d'encodeur QPACK, si une
     *                            table dynamique a été annoncée
     */
    public function __construct(
        private readonly QpackDecoder $qpack = new QpackDecoder(),
        private readonly int $maxBodyLength = 64 * 1024 * 1024,
        ?MessageStreamParser $parser = null,
    ) {
        $this->parser = $parser ?? ParserFactory::message();
    }

    /**
     * @param string $bytes contenu complet d'un sens d'un flux de requête
     * @return ?Message null si des entrées QPACK manquent encore : rappeler avec les mêmes
     *                  octets après QpackDecoder::feedEncoderStream()
     */
    public function read(int $streamId, string $bytes): ?Message
    {
        $frames = [];
        foreach (Http3Frame::readAll($bytes) as $frame) {
            if (\in_array($frame->type, Http3Frame::FORBIDDEN_ON_REQUEST_STREAM, true)) {
                throw new ParseException('Trame HTTP/3 interdite sur un flux de requête.');
            }
            // Les autres types, PUSH_PROMISE compris, ne portent rien du message.
            if ($frame->type === Http3Frame::HEADERS || $frame->type === Http3Frame::DATA) {
                $frames[] = $frame;
            }
        }

        // Tout vérifier avant de décoder : chaque bloc lu est acquitté une seule fois.
        foreach ($frames as $frame) {
            if ($frame->type === Http3Frame::HEADERS && $this->qpack->isBlocked($frame->payload)) {
                return null;
            }
        }

        $exchange = new HttpExchange('3', $this->maxBodyLength);
        $last = \count($frames) - 1;
        foreach ($frames as $i => $frame) {
            if ($frame->type === Http3Frame::HEADERS) {
                $exchange->addFields($this->qpack->decode($streamId, $frame->payload), $i === $last);
            } else {
                $exchange->addData($frame->payload);
            }
        }

        return $exchange->finish($this->parser);
    }
}
