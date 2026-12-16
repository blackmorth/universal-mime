<?php

declare(strict_types=1);

namespace UniversalMime\Model;

use UniversalMime\Attributes\RFC;

/**
 * A MIME entity (RFC 2045 §2.4): headers, a body, and parts if it is a multipart.
 * Message and Part implement it: whatever only reads the content accepts either.
 */
#[RFC([['2045', 'MIME Message Format']])]
interface Entity
{
    public function headers(): HeaderBag;

    public function body(): ?Body;

    /**
     * The parts of a multipart (RFC 2046 §5.1), empty otherwise.
     *
     * @return Part[]
     */
    public function bodyParts(): array;

    /**
     * The content seen as a part: without the headers specific to a message (From, Subject…).
     */
    public function content(): Part;

    public function contentType(): ContentType;

    public function textContents(): string;

    public function readableText(): string;
}
