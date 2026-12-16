<?php

declare(strict_types=1);

namespace UniversalMime\Mhtml;

use UniversalMime\Model\Entity;
use UniversalMime\Attributes\RFC;
use UniversalMime\Email\AttachmentSource;
use UniversalMime\Exception\ParseException;
use UniversalMime\Model\Body;
use UniversalMime\Model\ContentType;
use UniversalMime\Model\Header;
use UniversalMime\Model\HeaderBag;
use UniversalMime\Model\Part;

/**
 * Compound document (MHTML, multipart/related): an HTML page and the resources it
 * refers to by "cid:" or by Content-Location, like an archived web page (.mht).
 */
#[RFC([
    ['2557', 'MIME Encapsulation of Aggregate Documents, such as HTML (MHTML)'],
    ['2387', 'The MIME Multipart/Related Content-type'],
    ['2392', 'Content-ID and Message-ID Uniform Resource Locators'],
])]
final class RelatedDocument
{
    /** RFC 2557 §5 (e): placeholder base when nothing gives an absolute URI. */
    public const FALLBACK_BASE = 'thismessage:/';

    private readonly string $base;

    /**
     * @param ?string $retrievalUri URI the document was retrieved from (RFC 2557 §5 (d))
     */
    private function __construct(private readonly Part $related, ?string $retrievalUri)
    {
        $this->base = self::baseOf($related, $retrievalUri ?? self::FALLBACK_BASE);
    }

    public static function from(Entity $entity, ?string $retrievalUri = null): self
    {
        $part = $entity->content();
        if ($part->contentType()->mime() !== 'multipart/related') {
            throw new ParseException('An MHTML document is a multipart/related.');
        }

        return new self($part, $retrievalUri);
    }

    /**
     * Builds the document: the page, then each resource under the URI that refers to it
     * in the page (relative to $location, or absolute).
     *
     * @param array<string, AttachmentSource> $resources URI => fichier
     * @param ?string $location URI of the page; relative URIs are resolved against it.
     *                          Each part then gets an absolute URI (RFC 2557 §9.2): browsers
     *                          only open a .mht in that form. Without it, the
     *                          URIs stay relative to "thismessage:/" (§9.4).
     */
    public static function build(string $html, array $resources, ?string $location = null): Part
    {
        $page = Part::text($html, 'html');
        $children = [$location === null ? $page : self::located($page, $location)];
        foreach ($resources as $uri => $file) {
            $uri = $location === null ? (string) $uri : UriReference::resolve($location, (string) $uri);
            $children[] = self::located($file->asAttachment(), $uri, inline: true);
        }

        // RFC 2387 §3.1: the type of the root part is mandatory.
        $type = (new ContentType('multipart', 'related'))->withParam('type', 'text/html');

        return new Part(new HeaderBag([new Header('Content-Type', $type->toHeaderValue())]), Body::fromString(''), $children);
    }

    /**
     * RFC 2387 §3.2: the part named by "start", otherwise the first.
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

        return $this->related->children[0] ?? throw new ParseException('Empty multipart/related.');
    }

    /**
     * The part a URI of the page refers to, or null (RFC 2557 §8.2 (e): then look for it
     * on the network). A relative URI is resolved against the base of $from, the page by default;
     * a base set by the page itself (HTML <base> element) goes in $documentBase.
     */
    public function resolve(string $reference, ?Part $from = null, ?string $documentBase = null): ?Part
    {
        $reference = self::unfolded($reference);
        // RFC 2557 §8.3: a "cid:" is compared to Content-IDs only.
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
     * The parts of the same multipart/related, descending into multipart/alternative
     * and other containers that do not open another document (RFC 2557 §9.6).
     *
     * @param ?array<Part> $within null to start from the multipart/related; an empty container
     *                              gives [] and must not restart from the root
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

    /** RFC 2557 §5 (b) and (c): the nearest absolute Content-Location serves as base. */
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

    /** RFC 2557 §4.4.2: a long URI is folded; its spaces do not belong to it. */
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
