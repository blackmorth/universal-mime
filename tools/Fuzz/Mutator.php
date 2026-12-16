<?php

declare(strict_types=1);

namespace UniversalMime\Tools\Fuzz;

/**
 * Random edits of a sample: flipped bits, inserted syntax tokens, cuts, splices of other samples.
 * Driven by mt_rand(), so that a seed replays the same inputs.
 */
final class Mutator
{
    /** Pieces of syntax that parsers branch on. */
    public const MIME_TOKENS = [
        "\r\n", "\n", "\r", "\r\n\r\n", '--', '-------', ':', ';', '=', '"', '\\', "\x00", "\xff", "\xc3", ' ', "\t",
        '=?utf-8?B?', '?=', '=?', '*0*=', '*1=', 'boundary=', "Content-Type: multipart/mixed; boundary=x\r\n",
        "Content-Transfer-Encoding: base64\r\n", "Content-Transfer-Encoding: quoted-printable\r\n",
        "Content-Length: 99999999\r\n", "Content-Length: -1\r\n", "Transfer-Encoding: chunked\r\n",
        "Content-Encoding: gzip\r\n", "\r\n--x\r\n", "\r\n--x--\r\n", 'message/rfc822',
        'message/partial; id=a; number=1; total=2', '<', '>', '@', '(', ')', ',', '%', '=3D', "=\r\n",
        "0\r\n\r\n", "ffffffff\r\n",
    ];

    /**
     * @param non-empty-list<string> $samples
     * @param non-empty-list<string> $tokens
     */
    public function __construct(private readonly array $samples, private readonly array $tokens) {}

    public function sample(): string
    {
        return $this->samples[array_rand($this->samples)];
    }

    public function mutate(string $input): string
    {
        for ($edits = mt_rand(1, 6); $edits > 0; $edits--) {
            $input = $this->edit($input);
        }

        return $input;
    }

    private function edit(string $input): string
    {
        $length = \strlen($input);
        $at = mt_rand(0, $length);

        return match (mt_rand(0, 8)) {
            0 => $this->flipBit($input),
            1 => substr($input, 0, $at) . $this->token() . substr($input, $at),
            2 => substr($input, 0, $at) . substr($input, $at + mt_rand(1, 64)),
            3 => substr($input, 0, $at),
            4 => substr($input, 0, $at) . substr($input, mt_rand(0, max(0, $length - 1)), mt_rand(1, 400)) . substr($input, $at),
            5 => substr($input, 0, $at) . substr($other = $this->sample(), mt_rand(0, \strlen($other))),
            6 => substr($input, 0, $at) . \chr(mt_rand(0, 255)) . substr($input, $at),
            7 => str_replace("\r\n", "\n", $input),
            default => $this->addHeader($input),
        };
    }

    private function flipBit(string $input): string
    {
        if ($input === '') {
            return $input;
        }
        $at = mt_rand(0, \strlen($input) - 1);
        $input[$at] = \chr((\ord($input[$at]) ^ (1 << mt_rand(0, 7))) & 0xFF);

        return $input;
    }

    private function addHeader(string $input): string
    {
        $end = strpos($input, "\r\n\r\n");

        return $end === false ? $input : substr($input, 0, $end) . "\r\n" . $this->token() . substr($input, $end);
    }

    private function token(): string
    {
        return $this->tokens[array_rand($this->tokens)];
    }
}
