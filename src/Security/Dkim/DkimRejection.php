<?php

declare(strict_types=1);

namespace UniversalMime\Security\Dkim;

/**
 * Stops the verification of a signature; becomes a DkimResult.
 *
 * @internal
 */
final class DkimRejection extends \RuntimeException
{
    public function __construct(public readonly DkimStatus $status, string $reason)
    {
        parent::__construct($reason);
    }
}
