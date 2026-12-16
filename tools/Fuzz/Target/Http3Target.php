<?php

declare(strict_types=1);

namespace UniversalMime\Tools\Fuzz\Target;

use UniversalMime\Exception\ParseException;
use UniversalMime\Http\Compression\QpackDecoder;
use UniversalMime\Http\Http3Reader;
use UniversalMime\Tools\Fuzz\Corpus;
use UniversalMime\Tools\Fuzz\FuzzTarget;
use UniversalMime\Tools\Fuzz\MessageInspector;
use UniversalMime\Tools\Fuzz\Mutator;
use UniversalMime\Tools\Fuzz\Outcome;

/** HTTP/3 request streams, sometimes after random QPACK encoder instructions. */
final class Http3Target implements FuzzTarget
{
    private readonly Mutator $mutator;

    public function __construct(Corpus $corpus, private readonly MessageInspector $inspector = new MessageInspector())
    {
        $this->mutator = new Mutator($corpus->http3Frames, ["\x00", "\xff", "\x01", "\x40", "\xc0", "\x3f"]);
    }

    public function nextInput(): string
    {
        return $this->mutator->mutate($this->mutator->sample());
    }

    public function exercise(string $input): Outcome
    {
        try {
            $qpack = new QpackDecoder(4096, 100);
            if (mt_rand(0, 1) === 1) {
                $qpack->feedEncoderStream(random_bytes(mt_rand(1, 40)));
            }
            $message = (new Http3Reader($qpack))->read(0, $input);
            if ($message !== null) {
                $this->inspector->inspect($message);
            }
        } catch (ParseException) {
            return Outcome::Rejected;
        }

        return Outcome::Accepted;
    }
}
