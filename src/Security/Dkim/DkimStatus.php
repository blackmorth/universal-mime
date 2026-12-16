<?php

declare(strict_types=1);

namespace UniversalMime\Security\Dkim;

use UniversalMime\Attributes\RFC;

/**
 * RFC 8601 results; the values are those of the Authentication-Results header.
 */
#[RFC([
    ['8601', 'Message Header Field for Indicating Message Authentication Status (section 2.7.1)'],
])]
enum DkimStatus: string
{
    case Pass = 'pass';
    /** The message changed since signing, or the signature is wrong. */
    case Fail = 'fail';
    /** Correct signature, but protecting too poorly to be relied upon. */
    case Policy = 'policy';
    /** DNS unreachable: try again later. */
    case TemporaryError = 'temperror';
    /** Unusable signature or key. */
    case PermanentError = 'permerror';
}
