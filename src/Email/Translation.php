<?php

declare(strict_types=1);

namespace UniversalMime\Email;

use UniversalMime\Attributes\RFC;
use UniversalMime\Model\Part;

/**
 * One version of the letter in one language, for MultilingualMessage::build().
 */
#[RFC([['8255', 'Multiple Language Content Type (sections 3.2, 5 and 7)']])]
final class Translation
{
    /**
     * @param string $language BCP 47 tag ("fr", "es-MX"); "zxx" for the part with no language
     * @param string $subject translated subject, shown instead of the email's subject
     * @param Part $content the body: Part::text(), a multipart/alternative…
     */
    public function __construct(
        public readonly string $language,
        public readonly string $subject,
        public readonly Part $content,
        public readonly ?TranslationType $type = null,
    ) {
    }
}
