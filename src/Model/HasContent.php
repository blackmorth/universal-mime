<?php

declare(strict_types=1);

namespace UniversalMime\Model;

use UniversalMime\Wire\Header\Charset;

/**
 * Ce que Message et Part ont en commun : un contenu décrit par des headers.
 */
trait HasContent
{
    /**
     * Le type annoncé, ou celui que la RFC impose quand il manque (RFC 2045 §5.2).
     */
    public function contentType(): ContentType
    {
        return $this->headers->contentType() ?? ContentType::fromHeaderValue($this->defaultContentType());
    }

    /**
     * Le corps converti en UTF-8 d'après son charset. À réserver aux contenus texte.
     */
    public function textContents(): string
    {
        $contents = $this->body === null ? '' : $this->body->contents();

        return Charset::toUtf8($contents, $this->contentType()->getParam('charset')?->value);
    }
}
