<?php

declare(strict_types=1);

namespace UniversalMime\Writer;

use UniversalMime\Model\HeaderBag;

/**
 * Corps assemblé et headers qui le décrivent : l'écriture d'un multipart peut changer
 * la boundary annoncée, les deux doivent donc circuler ensemble.
 *
 * @internal
 */
final class WrittenEntity
{
    public function __construct(
        public readonly HeaderBag $headers,
        public readonly string $body,
    ) {
    }
}
