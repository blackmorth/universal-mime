<?php

declare(strict_types=1);

namespace UniversalMime\Model;

use UniversalMime\Attributes\RFC;

/**
 * Une entité MIME (RFC 2045 §2.4) : des headers, un corps, et des parties si c'est un multipart.
 * Message et Part l'implémentent : ce qui ne lit que le contenu accepte l'un ou l'autre.
 */
#[RFC([['2045', 'MIME Message Format']])]
interface Entity
{
    public function headers(): HeaderBag;

    public function body(): ?Body;

    /**
     * Les parties d'un multipart (RFC 2046 §5.1), vide sinon.
     *
     * @return Part[]
     */
    public function bodyParts(): array;

    /**
     * Le contenu vu comme une partie : sans les headers propres à un message (From, Subject…).
     */
    public function content(): Part;

    public function contentType(): ContentType;

    public function textContents(): string;

    public function readableText(): string;
}
