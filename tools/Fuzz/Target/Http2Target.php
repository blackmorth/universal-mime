<?php

declare(strict_types=1);

namespace UniversalMime\Tools\Fuzz\Target;

use UniversalMime\Exception\ParseException;
use UniversalMime\Http\Http2Reader;
use UniversalMime\Tools\Fuzz\Corpus;
use UniversalMime\Tools\Fuzz\FuzzTarget;
use UniversalMime\Tools\Fuzz\MessageInspector;
use UniversalMime\Tools\Fuzz\Mutator;
use UniversalMime\Tools\Fuzz\Outcome;

/** HTTP/2 frames after the connection preface, fed in pieces split anywhere. */
final class Http2Target implements FuzzTarget
{
    private const PREFACE = "PRI * HTTP/2.0\r\n\r\nSM\r\n\r\n";

    private const FRAME_TOKENS = ["\x00", "\xff", "\x01", "\x04", "\x09", "\x80", "\x7f", "\x00\x00\x00\x00\x00\x00\x00\x00\x00"];

    private readonly Mutator $mutator;

    public function __construct(Corpus $corpus, private readonly MessageInspector $inspector = new MessageInspector())
    {
        $this->mutator = new Mutator($corpus->http2Frames, self::FRAME_TOKENS);
    }

    public function nextInput(): string
    {
        return self::PREFACE . $this->mutator->mutate($this->mutator->sample());
    }

    public function exercise(string $input): Outcome
    {
        $reader = new Http2Reader();
        try {
            foreach (str_split($input, mt_rand(1, 50)) as $piece) {
                foreach ($reader->feed($piece) as $received) {
                    $this->inspector->inspect($received->message);
                }
            }
        } catch (ParseException) {
            return Outcome::Rejected;
        }

        return Outcome::Accepted;
    }
}
