<?php

declare(strict_types=1);

namespace UniversalMime\Model;

use UniversalMime\Text\FlowedText;
use UniversalMime\Text\XmlText;
use UniversalMime\Wire\Header\Charset;

/**
 * Ce que Message et Part ont en commun : un contenu décrit par des headers.
 */
trait HasContent
{
    public function headers(): HeaderBag
    {
        return $this->headers;
    }

    public function body(): ?Body
    {
        return $this->body;
    }

    /**
     * Le type annoncé, ou celui que la RFC impose quand il manque (RFC 2045 §5.2).
     */
    public function contentType(): ContentType
    {
        return $this->headers->contentType() ?? ContentType::fromHeaderValue($this->defaultContentType());
    }

    /**
     * Le corps converti en UTF-8 d'après son charset. À réserver aux contenus texte. Pour du XML,
     * la BOM et la déclaration d'encodage comptent aussi (RFC 7303 §3.2).
     */
    public function textContents(): string
    {
        $contents = $this->body === null ? '' : $this->body->contents();
        $type = $this->contentType();
        $charset = $type->getParam('charset')?->value;

        return XmlText::isXml($type) ? XmlText::toUtf8($contents, $charset) : Charset::toUtf8($contents, $charset);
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
