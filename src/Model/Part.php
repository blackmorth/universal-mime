<?php

declare(strict_types=1);

namespace UniversalMime\Model;

use UniversalMime\Wire\Octets;
use UniversalMime\Text\FlowedText;
use UniversalMime\Attributes\RFC;

/**
 * Une partie MIME. Pour un multipart imbriqué, $children contient ses parties et $body
 * le texte brut dont elles viennent ; à l'écriture, $children l'emporte.
 */
#[RFC([
    ['2045', 'MIME Message Format'],
    ['2046', 'Media Types (Multipart Structure)'],
])]
final class Part implements Entity
{
    use HasContent;

    /** Longueur maximale d'une ligne "7bit" (RFC 2045 §2.7). */
    private const MAX_7BIT_LINE = 998;

    /**
     * @param Part[] $children
     * @param ?string $raw octets exacts reçus, gardés seulement pour les parties d'un
     *                     multipart/signed : la signature porte sur eux. L'écriture les reprend tels quels.
     * @param string $defaultType type imposé par le multipart parent quand Content-Type manque
     */
    public function __construct(
        public readonly HeaderBag $headers,
        public readonly Body $body,
        public readonly array $children = [],
        public readonly ?string $raw = null,
        private readonly string $defaultType = 'text/plain; charset=us-ascii',
    ) {
    }

    public function bodyParts(): array
    {
        return $this->children;
    }

    public function content(): Part
    {
        return $this;
    }

    private function defaultContentType(): string
    {
        return $this->defaultType;
    }

    /**
     * Texte UTF-8. Les fins de ligne deviennent CRLF, forme canonique du texte MIME.
     *
     * @param bool $flowed text/plain seulement : coupe les longues lignes en format=flowed
     *                     (RFC 3676), qu'un lecteur recolle en paragraphes
     */
    public static function text(string $text, string $subtype = 'plain', bool $flowed = false): self
    {
        $flowed = $flowed && $subtype === 'plain';
        $text = $flowed ? FlowedText::flow($text) : (preg_replace('/\r\n|\r|\n/', "\r\n", $text) ?? $text);
        $fits7Bit = !preg_match('/[^\x01-\x7F]|[^\r\n]{' . (self::MAX_7BIT_LINE + 1) . '}/', $text);

        return new self(
            new HeaderBag([
                new Header('Content-Type', "text/{$subtype}; charset=utf-8" . ($flowed ? '; format=flowed' : '')),
                new Header('Content-Transfer-Encoding', $fits7Bit ? '7bit' : 'quoted-printable'),
            ]),
            Body::fromString($text)
        );
    }

    /**
     * @param string|Body $contents un Body lu depuis un flux n'est chargé qu'à l'écriture ;
     *                              UniversalMime::writeChunks() l'encode alors par morceaux
     */
    public static function attachment(
        string|Body $contents,
        string $filename,
        string $mimeType = 'application/octet-stream'
    ): self {
        // RFC 2046 §5.2.1 : un message joint ne peut pas être encodé en base64.
        $encoding = str_starts_with(strtolower($mimeType), 'message/')
            ? (Octets::hasEightBit($contents instanceof Body ? $contents->contents() : $contents) ? '8bit' : '7bit')
            : 'base64';
        $disposition = new ContentDisposition('attachment', [new Parameter('filename', $filename)]);

        return new self(
            new HeaderBag([
                new Header('Content-Type', $mimeType),
                new Header('Content-Disposition', $disposition->toHeaderValue()),
                new Header('Content-Transfer-Encoding', $encoding),
            ]),
            $contents instanceof Body ? $contents : Body::fromString($contents)
        );
    }

    /**
     * Fichier affiché par le HTML qui le désigne en "cid:" (RFC 2392), en base64.
     *
     * @param string $contentId sans les chevrons
     */
    public static function inline(Body $contents, string $filename, string $mimeType, string $contentId): self
    {
        $disposition = new ContentDisposition('inline', [new Parameter('filename', $filename)]);

        return new self(
            new HeaderBag([
                new Header('Content-Type', $mimeType),
                new Header('Content-Disposition', $disposition->toHeaderValue()),
                new Header('Content-ID', "<{$contentId}>"),
                new Header('Content-Transfer-Encoding', 'base64'),
            ]),
            $contents
        );
    }

    /**
     * La boundary est choisie à l'écriture.
     */
    public static function multipart(string $subtype, self ...$children): self
    {
        return new self(
            new HeaderBag([new Header('Content-Type', "multipart/{$subtype}")]),
            Body::fromString(''),
            array_values($children)
        );
    }
}
