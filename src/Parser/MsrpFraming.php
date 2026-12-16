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
 * MSRP has no length: the message ends with "-------" + transaction identifier
 * + a flag ("$" complete, "+" more to come, "#" aborted). Without a body, this line
 * directly follows the headers.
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
            throw new ParseException('Truncated MSRP message: end-line missing.');
        }
        $this->flag = $match[1];
    }
}
