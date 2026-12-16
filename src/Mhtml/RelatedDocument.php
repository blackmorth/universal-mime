<?php

declare(strict_types=1);

namespace UniversalMime\Mhtml;

use UniversalMime\Attributes\RFC;
use UniversalMime\Email\AttachmentSource;
use UniversalMime\Exception\ParseException;
use UniversalMime\Model\Body;
use UniversalMime\Model\ContentType;
use UniversalMime\Model\Header;
use UniversalMime\Model\HeaderBag;
use UniversalMime\Model\Message;
use UniversalMime\Model\Part;

/**
 * Document composé (MHTML, multipart/related) : une page HTML et les ressources qu'elle
 * désigne par "cid:" ou par Content-Location, comme une page web archivée (.mht).
 */
#[RFC([
    ['2557', 'MIME Encapsulation of Aggregate Documents, such as HTML (MHTML)'],
    ['2387', 'The MIME Multipart/Related Content-type'],
    ['2392', 'Content-ID and Message-ID Uniform Resource Locators'],
])]
final class RelatedDocument
{
    /** RFC 2557 §5 (e) : base fictive quand rien ne donne d'URI absolue. */
    public const FALLBACK_BASE = 'thismessage:/';

    private readonly string $base;

    /**
     * @param ?string $retrievalUri URI d'où le document a été obtenu (RFC 2557 §5 (d))
     */
    private function __construct(private readonly Part $related, ?string $retrievalUri)
    {
        $this->base = self::baseOf($related, $retrievalUri ?? self::FALLBACK_BASE);
    }

    public static function from(Message|Part $entity, ?string $retrievalUri = null): self
    {
        $part = $entity instanceof Message ? $entity->content() : $entity;
        if ($part->contentType()->mime() !== 'multipart/related') {
            throw new ParseException('Un document MHTML est un multipart/related.');
        }

        return new self($part, $retrievalUri);
    }

    /**
     * Construit le document : la page, puis chaque ressource sous l'URI qui la désigne
     * dans la page (relative à $location, ou absolue).
     *
     * @param array<string, AttachmentSource> $resources URI => fichier
     * @param ?string $location URI de la page ; les URI relatives se résolvent contre elle.
     *                          Chaque partie reçoit alors une URI absolue (RFC 2557 §9.2) : les
     *                          navigateurs n'ouvrent un .mht que sous cette forme. Sans elle, les
     *                          URI restent relatives à "thismessage:/" (§9.4).
     */
    public static function build(string $html, array $resources, ?string $location = null): Part
    {
        $page = Part::text($html, 'html');
        $children = [$location === null ? $page : self::located($page, $location)];
        foreach ($resources as $uri => $file) {
            $uri = $location === null ? (string) $uri : UriReference::resolve($location, (string) $uri);
            $children[] = self::located($file->asAttachment(), $uri, inline: true);
        }

        // RFC 2387 §3.1 : le type de la partie principale est obligatoire.
        $type = (new ContentType('multipart', 'related'))->withParam('type', 'text/html');

        return new Part(new HeaderBag([new Header('Content-Type', $type->toHeaderValue())]), Body::fromString(''), $children);
    }

    /**
     * RFC 2387 §3.2 : la partie désignée par "start", sinon la première.
     */
    public function root(): Part
    {
        $start = $this->related->contentType()->getParam('start')?->value;
        if ($start !== null) {
            foreach ($this->related->children as $child) {
                if (self::contentId($child) === Header::bareIdentifier($start)) {
                    return $child;
                }
            }
        }

        return $this->related->children[0] ?? throw new ParseException('multipart/related vide.');
    }

    /**
     * La partie qu'une URI de la page désigne, ou null (RFC 2557 §8.2 (e) : à chercher alors
     * sur le réseau). Une URI relative se résout contre la base de $from, la page par défaut ;
     * une base posée par la page elle-même (élément HTML <base>) se passe dans $documentBase.
     */
    public function resolve(string $reference, ?Part $from = null, ?string $documentBase = null): ?Part
    {
        $reference = self::unfolded($reference);
        // RFC 2557 §8.3 : un "cid:" ne se compare qu'aux Content-ID.
        if (preg_match('/^cid:(.+)$/Dis', $reference, $m)) {
            $wanted = rawurldecode($m[1]);
            foreach ($this->parts() as $part) {
                if (self::contentId($part) === $wanted) {
                    return $part;
                }
            }

            return null;
        }

        $target = UriReference::resolve($documentBase ?? self::baseOf($from ?? $this->root(), $this->base), $reference);
        foreach ($this->parts() as $part) {
            $location = self::location($part);
            if ($location !== null && UriReference::resolve($this->base, $location) === $target) {
                return $part;
            }
        }

        return null;
    }

    /**
     * Les parties du même multipart/related, en descendant dans les multipart/alternative
     * et autres conteneurs qui n'ouvrent pas un autre document (RFC 2557 §9.6).
     *
     * @param ?array<Part> $within null pour partir du multipart/related ; un conteneur vide
     *                              donne [] et ne doit pas faire repartir de la racine
     * @return list<Part>
     */
    private function parts(?array $within = null): array
    {
        $found = [];
        foreach ($within ?? $this->related->children as $part) {
            $found[] = $part;
            if ($part->contentType()->isMultipart() && $part->contentType()->mime() !== 'multipart/related') {
                array_push($found, ...$this->parts($part->children));
            }
        }

        return $found;
    }

    /** RFC 2557 §5 (b) et (c) : la Content-Location absolue la plus proche sert de base. */
    private static function baseOf(Part $part, string $surroundingBase): string
    {
        $location = self::location($part);

        return $location === null ? $surroundingBase : UriReference::resolve($surroundingBase, $location);
    }

    private static function location(Part $part): ?string
    {
        $value = $part->headers->get('Content-Location')?->value;

        return $value === null ? null : self::unfolded($value);
    }

    /** RFC 2557 §4.4.2 : une URI longue est pliée ; ses espaces ne lui appartiennent pas. */
    private static function unfolded(string $uri): string
    {
        return preg_replace('/\s+/', '', $uri) ?? $uri;
    }

    private static function contentId(Part $part): ?string
    {
        $id = $part->headers->get('Content-ID')?->value;

        return $id === null ? null : Header::bareIdentifier($id);
    }

    private static function located(Part $part, string $uri, bool $inline = false): Part
    {
        $headers = $part->headers->with('Content-Location', $uri);
        if ($inline) {
            $headers = $headers->without('Content-Disposition');
        }

        return new Part($headers, $part->body, $part->children);
    }
}
