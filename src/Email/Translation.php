<?php

declare(strict_types=1);

namespace UniversalMime\Email;

use UniversalMime\Attributes\RFC;
use UniversalMime\Model\Part;

/**
 * Une version de la lettre dans une langue, pour MultilingualMessage::build().
 */
#[RFC([['8255', 'Multiple Language Content Type (sections 3.2, 5 et 7)']])]
final class Translation
{
    /**
     * @param string $language étiquette BCP 47 ("fr", "es-MX") ; "zxx" pour la partie sans langue
     * @param string $subject sujet traduit, montré à la place du sujet de l'email
     * @param Part $content le corps : Part::text(), un multipart/alternative…
     */
    public function __construct(
        public readonly string $language,
        public readonly string $subject,
        public readonly Part $content,
        public readonly ?TranslationType $type = null,
    ) {
    }
}
