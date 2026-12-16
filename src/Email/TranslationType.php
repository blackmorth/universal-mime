<?php

declare(strict_types=1);

namespace UniversalMime\Email;

use UniversalMime\Attributes\RFC;

/**
 * Values of the Content-Translation-Type header.
 */
#[RFC([['8255', 'Multiple Language Content Type (section 6)']])]
enum TranslationType: string
{
    /** The language the letter was written in. */
    case Original = 'original';
    /** Translated, or reviewed, by a person. */
    case Human = 'human';
    /** Translated by a machine, without review. */
    case Automated = 'automated';
}
