<?php

declare(strict_types=1);

namespace UniversalMime\Security\Dkim;

use UniversalMime\Attributes\RFC;

/**
 * Résultats de la RFC 8601 ; les valeurs sont celles du header Authentication-Results.
 */
#[RFC([
    ['8601', 'Message Header Field for Indicating Message Authentication Status (section 2.7.1)'],
])]
enum DkimStatus: string
{
    case Pass = 'pass';
    /** Le message a changé depuis la signature, ou la signature est fausse. */
    case Fail = 'fail';
    /** Signature juste, mais qui protège trop mal pour s'y fier. */
    case Policy = 'policy';
    /** DNS injoignable : réessayer plus tard. */
    case TemporaryError = 'temperror';
    /** Signature ou clé inutilisable. */
    case PermanentError = 'permerror';
}
