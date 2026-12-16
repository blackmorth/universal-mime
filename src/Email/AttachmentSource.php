<?php

declare(strict_types=1);

namespace UniversalMime\Email;

use UniversalMime\Model\Part;

/**
 * Un fichier à joindre ou à intégrer dans un email : en mémoire (AttachedFile) ou lu sur
 * le disque au moment de l'écriture (StreamedFile).
 */
interface AttachmentSource
{
    /** Le nom montré au destinataire, et celui qui désigne une image intégrée ("cid:nom"). */
    public function fileName(): string;

    public function asAttachment(): Part;

    /**
     * @param string $contentId sans les chevrons
     */
    public function asInline(string $contentId): Part;
}
