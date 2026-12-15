<?php

declare(strict_types=1);

namespace UniversalMime\Writer;

use UniversalMime\Attributes\RFC;
use UniversalMime\Exception\WriteException;
use UniversalMime\Model\ContentDisposition;
use UniversalMime\Model\ContentType;
use UniversalMime\Model\Header;
use UniversalMime\Model\HeaderBag;
use UniversalMime\Wire\Header\EncodedWordEncoder;
use UniversalMime\Wire\Header\HeaderCodec;

/**
 * Écrit des headers. Email : ASCII seul et lignes repliées. HTTP et SIP : UTF-8 tel
 * quel sur une seule ligne, car le repli y est interdit ou déconseillé.
 */
#[RFC([
    ['5322', 'Header Field Syntax and Folding'],
    ['2047', 'Encoded-Word in Header Fields'],
    ['2231', 'Extended Parameter Values'],
])]
final class HeaderWriter
{
    /** Le plus long mot qu'une ligne pliée de 76 caractères accueille après l'espace de tête. */
    private const FOLDABLE_WORD = 75;

    public function __construct(private readonly HeaderCodec $codec = new HeaderCodec())
    {
    }

    /**
     * @param bool $allowsEscapedNul SIP seulement : "\" suivi d'un octet nul est permis entre
     *                               guillemets (quoted-pair, RFC 3261 §25.1)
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

        // Un retour à la ligne dans une valeur permettrait d'injecter d'autres headers, et un
        // octet nul tronquerait la valeur chez certains destinataires.
        $forbidden = $allowsEscapedNul ? '/[\r\n]|(?<!\\\\)\x00/' : '/[\r\n\x00]/';
        if (preg_match($forbidden, $header->value)) {
            throw new WriteException("Retour à la ligne ou octet nul dans le header {$header->name}.");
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

        // RFC 7578 §4.2 : pas de forme étendue "filename*" dans un formulaire.
        return $disposition->type() === 'form-data' ? $value : $disposition->toHeaderValue($isEmail);
    }

    /**
     * Une valeur ASCII reste telle quelle, sauf dans un courrier si un mot dépasse ce que
     * le pliage sait couper : ses paramètres sont alors réécrits en segments (RFC 2231 §3).
     */
    private function keepsAsIs(string $value, bool $isEmail): bool
    {
        return $this->isAscii($value) && !($isEmail && preg_match('/[^ \t]{' . (self::FOLDABLE_WORD + 1) . ',}/', $value));
    }

    private function isAscii(string $value): bool
    {
        return !preg_match('/[\x80-\xFF]/', $value);
    }
}
