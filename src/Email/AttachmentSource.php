<?php

declare(strict_types=1);

namespace UniversalMime\Email;

use UniversalMime\Model\Part;

/**
 * A file to attach to or embed in an email: in memory (AttachedFile) or read from
 * disk at write time (StreamedFile).
 */
interface AttachmentSource
{
    /** The name shown to the recipient, and the one that refers to an embedded image ("cid:name"). */
    public function fileName(): string;

    public function asAttachment(): Part;

    /**
     * @param string $contentId without angle brackets
     */
    public function asInline(string $contentId): Part;
}
