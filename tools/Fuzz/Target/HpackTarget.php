<?php

declare(strict_types=1);

namespace UniversalMime\Tools\Fuzz\Target;

use UniversalMime\Exception\ParseException;
use UniversalMime\Http\Compression\HpackDecoder;
use UniversalMime\Tools\Fuzz\Corpus;
use UniversalMime\Tools\Fuzz\FuzzTarget;
use UniversalMime\Tools\Fuzz\Mutator;
use UniversalMime\Tools\Fuzz\Outcome;

/** HPACK header blocks (RFC 7541): random octets, or the block of an HTTP/2 frame mutated. */
final class HpackTarget implements FuzzTarget
{
    private const FRAME_HEADER = 9;

    private readonly Mutator $mutator;

    public function __construct(Corpus $corpus)
    {
        $this->mutator = new Mutator($corpus->http2Frames, ["\x80", "\xff", "\x3f\xe1\x1f"]);
    }

    public function nextInput(): string
    {
        if (mt_rand(0, 1) === 0) {
            return random_bytes(mt_rand(1, 64));
        }
        $frame = $this->mutator->sample();
        $length = \ord($frame[0]) << 16 | \ord($frame[1]) << 8 | \ord($frame[2]);

        return $this->mutator->mutate(substr($frame, self::FRAME_HEADER, max(1, $length)));
    }

    public function exercise(string $input): Outcome
    {
        try {
            (new HpackDecoder())->decode($input);
        } catch (ParseException) {
            return Outcome::Rejected;
        }

        return Outcome::Accepted;
    }
}
