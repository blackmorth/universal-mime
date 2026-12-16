<?php

declare(strict_types=1);

namespace UniversalMime\Text;

use UniversalMime\Attributes\RFC;
use UniversalMime\Model\ContentType;
use UniversalMime\Wire\Header\Charset;

/**
 * Un document XML en UTF-8, d'après l'ordre de priorité de la RFC 7303 §3.2 : la BOM,
 * puis le paramètre charset, puis la déclaration d'encodage, sinon UTF-8 (XML §4.3.3).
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
                // §3.3 : la BOM est une signature, pas un caractère du document.
                return self::declaredUtf8(Charset::toUtf8(substr($bytes, \strlen($bom)), $bomCharset));
            }
        }
        $declared = preg_match(self::DECLARATION, $bytes, $match) ? $match[1] : null;

        return self::declaredUtf8(Charset::toUtf8($bytes, $charset ?? $declared ?? 'utf-8'));
    }

    /**
     * §3.1 : le texte rendu est en UTF-8 ; une déclaration qui dit autre chose est corrigée,
     * pour qu'un analyseur XML ne le relise pas dans le mauvais encodage.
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
