<?php

declare(strict_types=1);

namespace UniversalMime\Email;

use UniversalMime\Model\Entity;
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
 * Email in several languages (multipart/multilingual): a preface, then the same
 * letter translated, each translation being an attached message with its Content-Language.
 */
#[RFC([['8255', 'Multiple Language Content Type']])]
final class MultilingualMessage
{
    /** RFC 8255 §3.3 and BCP 47: content with no language. */
    private const LANGUAGE_INDEPENDENT = 'zxx';

    /**
     * @param non-empty-array<string, Part> $translations by language tag, in message order
     */
    private function __construct(
        public readonly Part $preface,
        private readonly array $translations,
        private readonly LanguageMatcherInterface $matcher,
    ) {
    }

    public static function from(Entity $entity, LanguageMatcherInterface $matcher = new Rfc4647LanguageMatcher()): self
    {
        $part = $entity->content();
        if ($part->contentType()->mime() !== 'multipart/multilingual') {
            throw new ParseException('A multilingual message is a multipart/multilingual.');
        }
        $translations = [];
        foreach (\array_slice($part->children, 1) as $translation) {
            $language = self::token($translation, 'Content-Language')
                ?? throw new ParseException('Language part without Content-Language (RFC 8255 §3.2).');
            $translations[$language] ??= $translation;
        }
        if ($translations === []) {
            throw new ParseException('A multilingual message has a preface and at least one translation (RFC 8255 §3).');
        }

        return new self($part->children[0], $translations, $matcher);
    }

    /**
     * Composes the content of a multilingual email, to set with Message::withReplacedContent().
     * Order required by RFC 8255 §3: preface, translations (most likely first),
     * then the part with no language ("zxx") if there is one.
     *
     * @param string $preface explanation for clients that do not know this type,
     *                        preferably in each of the languages (§3.1)
     * @throws WriteException without a translation, or with a "zxx" part that is not the last
     */
    public static function build(string $preface, Translation ...$translations): Part
    {
        $languages = array_map(static fn (Translation $translation): string => strtolower($translation->language), $translations);
        $independent = array_keys($languages, self::LANGUAGE_INDEPENDENT, true);
        if (\count($independent) === \count($languages) || array_diff($independent, [\count($languages) - 1]) !== []) {
            throw new WriteException('At least one translation, and a single "zxx" part, last (RFC 8255 §3, §3.3).');
        }

        return Part::multipart('multilingual', Part::text($preface), ...array_map(self::languagePart(...), $translations));
    }

    /** §3.2: an attached message, with its language and subject. */
    private static function languagePart(Translation $translation): Part
    {
        $letter = UniversalMime::write(Message::withContent(null, new HeaderBag([new Header('Subject', $translation->subject)]), $translation->content));
        // §3.2: message/global only if the attached message is not ASCII.
        $headers = [
            new Header('Content-Type', Octets::isSevenBit($letter) ? 'message/rfc822' : 'message/global'),
            new Header('Content-Language', $translation->language),
        ];
        if ($translation->type !== null) {
            $headers[] = new Header('Content-Translation-Type', $translation->type->value);
        }

        return new Part(new HeaderBag($headers), Body::fromString($letter));
    }

    /** @return list<string> the offered languages, in message order */
    public function languages(): array
    {
        return array_values(array_diff(self::tags($this->translations), [self::LANGUAGE_INDEPENDENT]));
    }

    /**
     * The letter to show (RFC 8255 §4): the best language for the preferences,
     * else the part with no language, else the first translation.
     *
     * @param list<string> $preferredLanguages e.g. ["fr-BE", "en"], in order of preference
     * @param bool $avoidMachineTranslation prefer an original or a human translation in
     *                                      a less preferred language over a machine translation
     */
    public function bestFor(array $preferredLanguages, bool $avoidMachineTranslation = false): Message
    {
        $human = array_filter($this->translations, static fn (Part $p): bool => self::token($p, 'Content-Translation-Type') !== TranslationType::Automated->value);
        $language = ($avoidMachineTranslation ? $this->matcher->match($preferredLanguages, self::tags($human)) : null)
            ?? $this->matcher->match($preferredLanguages, self::tags($this->translations))
            ?? (isset($this->translations[self::LANGUAGE_INDEPENDENT]) ? self::LANGUAGE_INDEPENDENT : array_key_first($this->translations));

        $message = UniversalMime::open($this->translations[$language]);
        if (!$message instanceof Message) {
            throw new ParseException('A language part must be a message/rfc822 or message/global (RFC 8255 §3.2).');
        }

        return $message;
    }

    /**
     * PHP turns a numeric key ("123") into an integer: tags are returned as strings.
     *
     * @param array<array-key, Part> $translations
     * @return list<string>
     */
    private static function tags(array $translations): array
    {
        return array_map(strval(...), array_keys($translations));
    }

    /** Language tags and translation types compare case-insensitively. */
    private static function token(Part $part, string $header): ?string
    {
        $value = $part->headers->get($header)?->value;

        return $value === null ? null : strtolower(trim($value));
    }
}
