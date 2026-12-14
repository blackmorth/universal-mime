<?php

declare(strict_types=1);

namespace UniversalMime\Parser;

use UniversalMime\Attributes\RFC;
use UniversalMime\Exception\ParseException;
use UniversalMime\Parser\Stream\DelimitedBody;
use UniversalMime\Parser\Stream\MemoryStream;
use UniversalMime\Parser\Stream\StreamInterface;
use UniversalMime\Wire\Header\RawHeaderBlock;
use UniversalMime\Wire\Header\RawHeaderLine;

/**
 * MSRP n'a pas de longueur : le message finit par "-------" + identifiant de transaction
 * + un drapeau ("$" complet, "+" suite à venir, "#" abandonné). Sans corps, cette ligne
 * suit directement les headers.
 */
#[RFC([
    ['4975', 'Message Session Relay Protocol: Framing (section 7.1)'],
])]
final class MsrpFraming
{
    public readonly RawHeaderBlock $headers;
    public readonly MemoryStream $body;
    public readonly string $flag;

    public function __construct(StreamInterface $stream, string $transactionId)
    {
        $endLine = '/^-------' . preg_quote($transactionId, '/') . '([$+#])\r?\n?\z/';
        $isEndLine = static fn (string $line): bool => preg_match($endLine, $line) === 1;

        $this->headers = new RawHeaderBlock();
        while (!$this->headers->isComplete() && ($line = $stream->readLine()) !== null) {
            if ($isEndLine($line)) {
                $stream->unshift($line);
                break;
            }
            $this->headers->addLine(new RawHeaderLine($line));
        }

        $this->body = DelimitedBody::read($stream, $isEndLine);

        if (!preg_match($endLine, $stream->readLine() ?? '', $match)) {
            throw new ParseException('Message MSRP tronqué : ligne de fin absente.');
        }
        $this->flag = $match[1];
    }
}
