<?php

declare(strict_types=1);

namespace UniversalMime\Text;

use UniversalMime\Attributes\RFC;
use UniversalMime\Model\ContentType;
use UniversalMime\Wire\Header\Charset;

/**
 * An XML document in UTF-8, following the priority order of RFC 7303 §3.2: the BOM,
 * then the charset parameter, then the encoding declaration, otherwise UTF-8 (XML §4.3.3).
 */
#[RFC([['7303', 'XML Media Types (section 3)'], ['6839', 'Media type suffixes (+xml)']])]
final class XmlText
{
    private const BOMS = ["\xEF\xBB\xBF" => 'utf-8', "\xFE\xFF" => 'utf-16be', "\xFF\xFE" => 'utf-16le'];
    private const DECLARATION = '/^<\?xml\s[^>]*?\bencoding\s*=\s*["\']([A-Za-z][A-Za-z0-9._-]*)["\']/';

    public static function isXml(ContentType $type): bool
    {
        return \in_array($type->mime(), ['application/xml', 'text/xml'], true) || str_ends_with($type->mime(), '+xml');
    }

    public static function toUtf8(string $bytes, ?string $charset): string
    {
        foreach (self::BOMS as $bom => $bomCharset) {
            if (str_starts_with($bytes, $bom)) {
                // §3.3: the BOM is a signature, not a character of the document.
                return self::declaredUtf8(Charset::toUtf8(substr($bytes, \strlen($bom)), $bomCharset));
            }
        }
        $declared = preg_match(self::DECLARATION, $bytes, $match) ? $match[1] : null;

        return self::declaredUtf8(Charset::toUtf8($bytes, $charset ?? $declared ?? 'utf-8'));
    }

    /**
     * §3.1: the returned text is UTF-8; a declaration saying otherwise is corrected,
     * so that an XML parser does not read it again in the wrong encoding.
     */
    private static function declaredUtf8(string $xml): string
    {
        return preg_replace_callback(
            self::DECLARATION,
            static fn (array $match): string => str_replace($match[1], 'UTF-8', $match[0]),
            $xml,
            1
        ) ?? $xml;
    }
}
