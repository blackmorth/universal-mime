<?php

declare(strict_types=1);

namespace UniversalMime\Tools\Fuzz\Target;

use UniversalMime\Exception\ParseException;
use UniversalMime\Exception\WriteException;
use UniversalMime\Tools\Fuzz\Corpus;
use UniversalMime\Tools\Fuzz\FuzzTarget;
use UniversalMime\Tools\Fuzz\Mutator;
use UniversalMime\Tools\Fuzz\Outcome;
use UniversalMime\UniversalMime;

/** A CPIM message (RFC 3862), read and written back. */
final class CpimTarget implements FuzzTarget
{
    /** RFC 3862 §6.4. */
    private const SAMPLE = "From: MR SANDERS <im:piglet@100akerwood.com>\r\nTo: Depressed Donkey <im:eeyore@100akerwood.com>\r\n"
        . "DateTime: 2000-12-13T13:40:00-08:00\r\nSubject: the weather will be fine today\r\n"
        . "NS: MyFeatures <mid:MessageFeatures@id.foo.com>\r\nRequire: MyFeatures.VitalMessageOption\r\n"
        . "MyFeatures.VitalMessageOption: Confirmation-requested\r\n\r\n"
        . "Content-type: text/xml; charset=utf-8\r\nContent-ID: <1234567890@foo.com>\r\n\r\n"
        . "<body>Here is the text of my message.</body>\r\n";

    private readonly Mutator $mutator;

    public function __construct(Corpus $corpus)
    {
        $this->mutator = new Mutator($corpus->messages, Mutator::MIME_TOKENS);
    }

    public function nextInput(): string
    {
        return $this->mutator->mutate(self::SAMPLE);
    }

    public function exercise(string $input): Outcome
    {
        try {
            UniversalMime::parseCpim(UniversalMime::writeCpim(UniversalMime::parseCpim($input)));
        } catch (ParseException|WriteException) {
            return Outcome::Rejected;
        }

        return Outcome::Accepted;
    }
}
