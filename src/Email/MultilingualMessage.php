<?php

declare(strict_types=1);

namespace UniversalMime\Email;

use UniversalMime\Attributes\RFC;
use UniversalMime\Exception\ParseException;
use UniversalMime\Exception\WriteException;
use UniversalMime\Language\LanguageMatcherInterface;
use UniversalMime\Language\Rfc4647LanguageMatcher;
use UniversalMime\Model\Body;
use UniversalMime\Model\Header;
use UniversalMime\Model\HeaderBag;
use UniversalMime\Model\Message;
use UniversalMime\Model\Part;
use UniversalMime\UniversalMime;
use UniversalMime\Wire\Octets;

/**
 * Email en plusieurs langues (multipart/multilingual) : une préface, puis la même
 * lettre traduite, chaque traduction étant un message joint avec sa Content-Language.
 */
#[RFC([['8255', 'Multiple Language Content Type']])]
final class MultilingualMessage
{
    /** RFC 8255 §3.3 et BCP 47 : contenu sans langue. */
    private const LANGUAGE_INDEPENDENT = 'zxx';

    /**
     * @param non-empty-array<string, Part> $translations par étiquette de langue, dans l'ordre du message
     */
    private function __construct(
        public readonly Part $preface,
        private readonly array $translations,
        private readonly LanguageMatcherInterface $matcher,
    ) {
    }

    public static function from(Message|Part $entity, LanguageMatcherInterface $matcher = new Rfc4647LanguageMatcher()): self
    {
        $part = $entity instanceof Message ? $entity->content() : $entity;
        if ($part->contentType()->mime() !== 'multipart/multilingual') {
            throw new ParseException('Un message multilingue est un multipart/multilingual.');
        }
        $translations = [];
        foreach (\array_slice($part->children, 1) as $translation) {
            $language = self::token($translation, 'Content-Language')
                ?? throw new ParseException('Partie de langue sans Content-Language (RFC 8255 §3.2).');
            $translations[$language] ??= $translation;
        }
        if ($translations === []) {
            throw new ParseException('Un message multilingue a une préface et au moins une traduction (RFC 8255 §3).');
        }

        return new self($part->children[0], $translations, $matcher);
    }

    /**
     * Compose le contenu d'un email multilingue, à placer avec Message::withReplacedContent().
     * Ordre imposé par la RFC 8255 §3 : préface, traductions (la plus probable d'abord),
     * puis la partie sans langue ("zxx") s'il y en a une.
     *
     * @param string $preface explication pour les clients qui ne connaissent pas ce type,
     *                        de préférence dans chacune des langues (§3.1)
     * @throws WriteException sans traduction, ou avec une partie "zxx" qui n'est pas la dernière
     */
    public static function build(string $preface, Translation ...$translations): Part
    {
        $languages = array_map(static fn (Translation $translation): string => strtolower($translation->language), $translations);
        $independent = array_keys($languages, self::LANGUAGE_INDEPENDENT, true);
        if (\count($independent) === \count($languages) || array_diff($independent, [\count($languages) - 1]) !== []) {
            throw new WriteException('Au moins une traduction, et une seule partie "zxx", en dernier (RFC 8255 §3, §3.3).');
        }

        return Part::multipart('multilingual', Part::text($preface), ...array_map(self::languagePart(...), $translations));
    }

    /** §3.2 : un message joint, avec sa langue et son sujet. */
    private static function languagePart(Translation $translation): Part
    {
        $letter = UniversalMime::write(Message::withContent(null, new HeaderBag([new Header('Subject', $translation->subject)]), $translation->content));
        // §3.2 : message/global seulement si le message joint n'est pas en ASCII.
        $headers = [
            new Header('Content-Type', Octets::isSevenBit($letter) ? 'message/rfc822' : 'message/global'),
            new Header('Content-Language', $translation->language),
        ];
        if ($translation->type !== null) {
            $headers[] = new Header('Content-Translation-Type', $translation->type->value);
        }

        return new Part(new HeaderBag($headers), Body::fromString($letter));
    }

    /** @return list<string> les langues proposées, dans l'ordre du message */
    public function languages(): array
    {
        return array_values(array_diff(self::tags($this->translations), [self::LANGUAGE_INDEPENDENT]));
    }

    /**
     * La lettre à montrer (RFC 8255 §4) : la meilleure langue d'après les préférences,
     * sinon la partie sans langue, sinon la première traduction.
     *
     * @param list<string> $preferredLanguages ex. ["fr-BE", "en"], par ordre de préférence
     * @param bool $avoidMachineTranslation préférer un original ou une traduction humaine dans
     *                                      une langue moins aimée à une traduction automatique
     */
    public function bestFor(array $preferredLanguages, bool $avoidMachineTranslation = false): Message
    {
        $human = array_filter($this->translations, static fn (Part $p): bool => self::token($p, 'Content-Translation-Type') !== TranslationType::Automated->value);
        $language = ($avoidMachineTranslation ? $this->matcher->match($preferredLanguages, self::tags($human)) : null)
            ?? $this->matcher->match($preferredLanguages, self::tags($this->translations))
            ?? (isset($this->translations[self::LANGUAGE_INDEPENDENT]) ? self::LANGUAGE_INDEPENDENT : array_key_first($this->translations));

        $message = UniversalMime::open($this->translations[$language]);
        if (!$message instanceof Message) {
            throw new ParseException('Une partie de langue doit être un message/rfc822 ou message/global (RFC 8255 §3.2).');
        }

        return $message;
    }

    /**
     * PHP change une clé numérique ("123") en entier : on rend les étiquettes en chaînes.
     *
     * @param array<array-key, Part> $translations
     * @return list<string>
     */
    private static function tags(array $translations): array
    {
        return array_map(strval(...), array_keys($translations));
    }

    /** Étiquettes de langue et types de traduction se comparent sans tenir compte de la casse. */
    private static function token(Part $part, string $header): ?string
    {
        $value = $part->headers->get($header)?->value;

        return $value === null ? null : strtolower(trim($value));
    }
}
