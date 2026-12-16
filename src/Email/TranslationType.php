<?php

declare(strict_types=1);

namespace UniversalMime\Email;

use UniversalMime\Attributes\RFC;

/**
 * Valeurs du header Content-Translation-Type.
 */
#[RFC([['8255', 'Multiple Language Content Type (section 6)']])]
enum TranslationType: string
{
    /** La langue dans laquelle la lettre a été écrite. */
    case Original = 'original';
    /** Traduite, ou relue, par une personne. */
    case Human = 'human';
    /** Traduite par une machine, sans relecture. */
    case Automated = 'automated';
}
