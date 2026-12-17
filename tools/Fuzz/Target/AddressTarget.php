<?php

declare(strict_types=1);

namespace UniversalMime\Tools\Fuzz\Target;

use UniversalMime\Email\AddressList;
use UniversalMime\Exception\InvalidAddressException;
use UniversalMime\Exception\ParseException;
use UniversalMime\Exception\WriteException;
use UniversalMime\Tools\Fuzz\FuzzTarget;
use UniversalMime\Tools\Fuzz\Mutator;
use UniversalMime\Tools\Fuzz\Outcome;
use UniversalMime\Tools\Fuzz\UnstableRewrite;
use UniversalMime\UniversalMime;

/**
 * Address lists alone, where every rewrite instability found so far came from: the message must
 * rewrite to the same octets, and each list read with AddressList must write back to a list
 * that reads and writes the same.
 */
final class AddressTarget implements FuzzTarget
{
    private const HEADERS = ['From', 'To', 'Cc', 'Reply-To', 'Sender'];

    /** RFC 5322 §3.4 and appendix A, RFC 2047 §8, RFC 6532 and cases met in the wild. */
    private const LISTS = [
        'John Doe <jdoe@machine.example>',
        '"Joe Q. Public" <john.q.public@example.com>',
        'Mary Smith <mary@x.test>, jdoe@example.org, Who? <one@y.test>',
        '<boss@nil.test>, "Giant; \"Big\" Box" <sysservices@example.net>',
        'A Group:Ed Jones <c@a.test>,joe@where.test,John <jdoe@one.test>;',
        'Undisclosed recipients:;',
        'Pete(A nice \) chap) <pete(his account)@silly.test(his host)>',
        '=?ISO-8859-1?Q?Keld_J=F8rn_Simonsen?= <keld@dkuug.dk>',
        '=?US-ASCII?Q?Keith_Moore?= <moore@cs.utk.edu>',
        '=?ISO-8859-1?Q?Andr=E9?= Pirard <PIRARD@vm1.ulg.ac.be>',
        '"Dupont, Élodie" <elodie@example.com>, Zoé Noël <zoé@exemple.fr>',
        "Manal A\x89ccount <m@example.com>",
        '"Smith, J." <j@example.com>, (comment) x@example.com',
        'a=?UTF-8?B?w6k=?=b <a@example.com>',
        'Mary Smith <@node.test:mary@example.net>',
        '"quoted@local"@example.com',
        '"Joe Q. Public" <john.q.public@example.com>, ',
    ];

    private const TOKENS = [
        '"', '\\', '<', '>', '@', ',', ';', ':', '(', ')', '.', ' ', "\t", "\r\n ", '=?', '?=', '=?UTF-8?B?',
        '=?unknown-8bit?Q?', '?Q?', '_', "\xff", "\xe9", "\xc3\xa9", '日本', "\x00", "\x0b", 'Group:', '@[127.0.0.1]',
    ];

    private readonly Mutator $mutator;

    public function __construct()
    {
        $this->mutator = new Mutator(self::LISTS, self::TOKENS);
    }

    public function nextInput(): string
    {
        $header = self::HEADERS[array_rand(self::HEADERS)];
        $second = $this->mutator->mutate($this->mutator->sample());

        return "{$header}: {$this->mutator->mutate($this->mutator->sample())}\r\nCc: {$second}\r\n\r\nx";
    }

    public function exercise(string $input): Outcome
    {
        try {
            $written = UniversalMime::write(UniversalMime::parse($input));
        } catch (ParseException|WriteException) {
            return Outcome::Rejected;
        }

        $reread = UniversalMime::parse($written);
        $rewritten = UniversalMime::write($reread);
        if ($rewritten !== $written) {
            throw new UnstableRewrite($written, $rewritten);
        }

        foreach ($reread->headers as $header) {
            try {
                $list = AddressList::parse($header->value)->toHeaderValue();
            } catch (InvalidAddressException) {
                continue;
            }
            $again = AddressList::parse($list)->toHeaderValue();
            if ($again !== $list) {
                throw new UnstableRewrite($list, $again);
            }
        }

        return Outcome::Accepted;
    }
}
