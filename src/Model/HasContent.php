<?php

declare(strict_types=1);

namespace UniversalMime\Model;

use UniversalMime\Text\FlowedText;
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

    /**
     * Le texte tel qu'un lecteur l'affiche : un text/plain en format=flowed a ses paragraphes
     * recollés (RFC 3676) ; les autres contenus sont rendus comme textContents().
     */
    public function readableText(): string
    {
        $type = $this->contentType();
        if ($type->mime() !== 'text/plain' || strtolower((string) $type->getParam('format')?->value) !== 'flowed') {
            return $this->textContents();
        }

        return FlowedText::unflow($this->textContents(), strtolower((string) $type->getParam('delsp')?->value) === 'yes');
    }
}
