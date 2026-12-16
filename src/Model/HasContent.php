<?php

declare(strict_types=1);

namespace UniversalMime\Model;

use UniversalMime\Text\FlowedText;
use UniversalMime\Text\XmlText;
use UniversalMime\Wire\Header\Charset;

/**
 * What Message and Part have in common: content described by headers.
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
     * The announced type, or the one the RFC imposes when it is missing (RFC 2045 §5.2).
     */
    public function contentType(): ContentType
    {
        return $this->headers->contentType() ?? ContentType::fromHeaderValue($this->defaultContentType());
    }

    /**
     * The body converted to UTF-8 from its charset. For text content only. For XML,
     * the BOM and the encoding declaration count too (RFC 7303 §3.2).
     */
    public function textContents(): string
    {
        $contents = $this->body === null ? '' : $this->body->contents();
        $type = $this->contentType();
        $charset = $type->getParam('charset')?->value;

        return XmlText::isXml($type) ? XmlText::toUtf8($contents, $charset) : Charset::toUtf8($contents, $charset);
    }

    /**
     * The text as a reader displays it: a format=flowed text/plain has its paragraphs
     * joined back (RFC 3676); other content is returned like textContents().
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
