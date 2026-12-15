<?php

declare(strict_types=1);

namespace UniversalMime\Email;

use UniversalMime\Attributes\RFC;
use UniversalMime\Exception\ParseException;
use UniversalMime\Model\Message;
use UniversalMime\Model\Part;
use UniversalMime\UniversalMime;

/**
 * Email en plusieurs langues (multipart/multilingual) : une préface, puis la même
 * lettre traduite, chaque traduction étant un message joint avec sa Content-Language.
 */
#[RFC([
    ['8255', 'Multiple Language Content Type'],
    ['4647', 'Matching of Language Tags'],
])]
final class MultilingualMessage
{
    /** RFC 8255 §3.3 et BCP 47 : contenu sans langue. */
    private const LANGUAGE_INDEPENDENT = 'zxx';

    /**
     * @param list<Part> $translations
     */
    private function __construct(
        public readonly Part $preface,
        private readonly array $translations,
    ) {
    }

    public static function from(Message|Part $entity): self
    {
        $part = $entity instanceof Message ? $entity->content() : $entity;
        if ($part->contentType()->mime() !== 'multipart/multilingual' || \count($part->children) < 2) {
            throw new ParseException('Un message multilingue est un multipart/multilingual avec une préface et au moins une traduction.');
        }
        $translations = array_values(\array_slice($part->children, 1));
        foreach ($translations as $translation) {
            // RFC 8255 §3.2 : chaque partie de langue DOIT annoncer sa langue.
            if (self::language($translation) === null) {
                throw new ParseException('Partie de langue sans Content-Language (RFC 8255 §3.2).');
            }
        }

        return new self($part->children[0], $translations);
    }

    /** @return list<string> les langues proposées, dans l'ordre du message */
    public function languages(): array
    {
        return array_values(array_filter(array_map(self::language(...), $this->translations), static fn (?string $l): bool => $l !== null && $l !== self::LANGUAGE_INDEPENDENT));
    }

    /**
     * La lettre à montrer (RFC 8255 §4) : la meilleure langue d'après les préférences
     * (correspondance RFC 4647), sinon la partie sans langue, sinon la première traduction.
     *
     * @param list<string> $preferredLanguages ex. ["fr-BE", "en"], par ordre de préférence
     * @param bool $avoidMachineTranslation préférer un original ou une traduction humaine dans
     *                                      une langue moins aimée à une traduction automatique
     */
    public function bestFor(array $preferredLanguages, bool $avoidMachineTranslation = false): Message
    {
        $candidates = $avoidMachineTranslation
            ? [array_values(array_filter($this->translations, static fn (Part $p): bool => self::translationType($p) !== 'automated')), $this->translations]
            : [$this->translations];

        foreach ($candidates as $parts) {
            foreach ($preferredLanguages as $range) {
                $match = self::lookup($parts, $range);
                if ($match !== null) {
                    return $this->open($match);
                }
            }
        }

        foreach ($this->translations as $part) {
            if (self::language($part) === self::LANGUAGE_INDEPENDENT) {
                return $this->open($part);
            }
        }

        return $this->open($this->translations[0]);
    }

    /**
     * RFC 4647 §3.4 (lookup) : la plage exacte, puis raccourcie d'un sous-tag à la fois ;
     * à défaut, §3.3.1 : une étiquette plus précise que la plage ("en" trouve "en-GB").
     *
     * @param list<Part> $parts
     */
    private static function lookup(array $parts, string $range): ?Part
    {
        $range = strtolower(trim($range));
        for ($truncated = $range; $truncated !== ''; $truncated = self::shorter($truncated)) {
            foreach ($parts as $part) {
                if (self::language($part) === $truncated) {
                    return $part;
                }
            }
        }
        foreach ($parts as $part) {
            if (str_starts_with((string) self::language($part), "{$range}-")) {
                return $part;
            }
        }

        return null;
    }

    /** RFC 4647 §3.4 : retire le dernier sous-tag, et un singleton resté seul en fin. */
    private static function shorter(string $range): string
    {
        $cut = strrpos($range, '-');
        $range = $cut === false ? '' : substr($range, 0, $cut);

        return preg_match('/-[a-z0-9]$/D', $range) ? substr($range, 0, -2) : $range;
    }

    private function open(Part $part): Message
    {
        $message = UniversalMime::open($part);
        if (!$message instanceof Message) {
            throw new ParseException('Une partie de langue doit être un message/rfc822 ou message/global (RFC 8255 §3.2).');
        }

        return $message;
    }

    private static function language(Part $part): ?string
    {
        $value = $part->headers->get('Content-Language')?->value;

        return $value === null ? null : strtolower(trim($value));
    }

    /** RFC 8255 §6 : original, human ou automated. */
    private static function translationType(Part $part): ?string
    {
        $value = $part->headers->get('Content-Translation-Type')?->value;

        return $value === null ? null : strtolower(trim($value));
    }
}
