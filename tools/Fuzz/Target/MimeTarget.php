<?php

declare(strict_types=1);

namespace UniversalMime\Tools\Fuzz\Target;

use UniversalMime\Exception\ParseException;
use UniversalMime\Exception\SecurityException;
use UniversalMime\Exception\WriteException;
use UniversalMime\Tools\Fuzz\Corpus;
use UniversalMime\Tools\Fuzz\FuzzTarget;
use UniversalMime\Tools\Fuzz\MessageInspector;
use UniversalMime\Tools\Fuzz\Mutator;
use UniversalMime\Tools\Fuzz\Outcome;
use UniversalMime\Tools\Fuzz\UnstableRewrite;
use UniversalMime\UniversalMime;

/** Any message: read, inspected, written, then read and written again to the same octets. */
final class MimeTarget implements FuzzTarget
{
    private readonly Mutator $mutator;

    public function __construct(Corpus $corpus, private readonly MessageInspector $inspector = new MessageInspector())
    {
        $this->mutator = new Mutator($corpus->messages, Mutator::MIME_TOKENS);
    }

    public function nextInput(): string
    {
        return $this->mutator->mutate($this->mutator->sample());
    }

    public function exercise(string $input): Outcome
    {
        try {
            $message = UniversalMime::parse($input);
            $this->inspector->inspect($message);
            $written = UniversalMime::write($message);
        } catch (ParseException|WriteException|SecurityException) {
            return Outcome::Rejected;
        }

        $reread = UniversalMime::parse($written);
        $this->inspector->inspect($reread);
        $rewritten = UniversalMime::write($reread);
        if ($rewritten !== $written) {
            throw new UnstableRewrite($written, $rewritten);
        }

        return Outcome::Accepted;
    }
}
