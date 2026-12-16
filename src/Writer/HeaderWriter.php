<?php

declare(strict_types=1);

namespace UniversalMime\Writer;

use UniversalMime\Wire\Octets;
use UniversalMime\Attributes\RFC;
use UniversalMime\Exception\WriteException;
use UniversalMime\Model\ContentDisposition;
use UniversalMime\Model\ContentType;
use UniversalMime\Model\Header;
use UniversalMime\Model\HeaderBag;
use UniversalMime\Wire\Header\EncodedWordEncoder;
use UniversalMime\Wire\Header\HeaderCodec;

/**
 * Writes headers. Email: ASCII only and folded lines. HTTP and SIP: UTF-8 as
 * is on a single line, since folding is forbidden or discouraged there.
 */
#[RFC([
    ['5322', 'Header Field Syntax and Folding'],
    ['2047', 'Encoded-Word in Header Fields'],
    ['2231', 'Extended Parameter Values'],
])]
final class HeaderWriter
{
    /** The longest word a folded 76-character line holds after the leading space. */
    private const FOLDABLE_WORD = 75;

    public function __construct(private readonly HeaderCodec $codec = new HeaderCodec())
    {
    }

    /**
     * @param bool $allowsEscapedNul SIP only: "\" followed by a NUL octet is allowed inside
     *                               quotes (quoted-pair, RFC 3261 §25.1)
     */
    public function write(HeaderBag $headers, bool $isEmail, bool $allowsEscapedNul = false): string
    {
        $block = '';
        foreach ($headers as $header) {
            $block .= $this->writeField($header, $isEmail, $allowsEscapedNul) . "\r\n";
        }

        return $block;
    }

    private function writeField(Header $header, bool $isEmail, bool $allowsEscapedNul): string
    {
        if (!Header::isValidName($header->name)) {
            throw new WriteException('Nom de header invalide : ' . json_encode($header->name));
        }

        // A line break in a value would allow injecting other headers, and a
        // NUL octet would truncate the value at some recipients.
        $forbidden = $allowsEscapedNul ? '/[\r\n]|(?<!\\\\)\x00/' : '/[\r\n\x00]/';
        if (preg_match($forbidden, $header->value)) {
            throw new WriteException("Line break or NUL octet in the {$header->name} header.");
        }

        $value = match ($header->lowerName()) {
            'content-type' => $this->contentType($header->value, $isEmail),
            'content-disposition' => $this->contentDisposition($header->value, $isEmail),
            default => $isEmail ? $this->emailValue($header) : $header->value,
        };

        $field = "{$header->name}: {$value}";

        return $isEmail ? $this->codec->fold($field) : $field;
    }

    private function emailValue(Header $header): string
    {
        return Header::holdsAddresses($header->name)
            ? EncodedWordEncoder::encodeAddresses($header->value)
            : EncodedWordEncoder::encodeText($header->value);
    }

    private function contentType(string $value, bool $isEmail): string
    {
        return $this->keepsAsIs($value, $isEmail) ? $value : ContentType::fromHeaderValue($value)->toHeaderValue($isEmail);
    }

    private function contentDisposition(string $value, bool $isEmail): string
    {
        if ($this->keepsAsIs($value, $isEmail)) {
            return $value;
        }

        $disposition = ContentDisposition::fromHeaderValue($value);

        // RFC 7578 §4.2: no "filename*" extended form in a form.
        return $disposition->type() === 'form-data' ? $value : $disposition->toHeaderValue($isEmail);
    }

    /**
     * An ASCII value stays as is, except in mail if a word exceeds what
     * folding can cut: its parameters are then rewritten as segments (RFC 2231 §3).
     */
    private function keepsAsIs(string $value, bool $isEmail): bool
    {
        return !Octets::hasEightBit($value) && !($isEmail && preg_match('/[^ \t]{' . (self::FOLDABLE_WORD + 1) . ',}/', $value));
    }

}
