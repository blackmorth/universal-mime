<?php

declare(strict_types=1);

namespace UniversalMime\Report;

use UniversalMime\Exception\WriteException;
use UniversalMime\Model\Body;
use UniversalMime\Model\Header;
use UniversalMime\Model\HeaderBag;
use UniversalMime\Model\Message;
use UniversalMime\Model\Part;
use UniversalMime\Writer\HeaderWriter;
use UniversalMime\Writer\MessageWriter;

/**
 * Ce que les avis de remise (RFC 3464) et de lecture (RFC 8098) partagent : un rapport
 * multipart/report (RFC 6522) fait d'un texte lisible, de champs pour les machines et,
 * en option, du message d'origine.
 *
 * @internal
 */
final class ReportFields
{
    /**
     * Champ "type; valeur" (address-type, mta-name-type…) : "rfc822" ou "dns" par défaut.
     */
    public static function typed(string $value, string $defaultType): string
    {
        if (preg_match('/^[A-Za-z0-9-]+\s*;/', $value)) {
            return $value;
        }

        return "{$defaultType}; {$value}";
    }

    /**
     * Blocs de champs séparés par une ligne vide (RFC 3464 §2.1, RFC 8098 §3.1).
     *
     * @param list<list<Header>> $blocks
     */
    public static function blocks(array $blocks): string
    {
        $writer = new HeaderWriter();

        return implode("\r\n", array_map(
            static fn (array $fields): string => $writer->write(new HeaderBag($fields), true),
            $blocks
        ));
    }

    public static function report(string $reportType, string $humanText, Part $machineReadable, ?Message $original, bool $headersOnly): Part
    {
        $children = [Part::text($humanText), $machineReadable];
        if ($original !== null) {
            $children[] = self::original($original, $headersOnly);
        }

        return new Part(
            new HeaderBag([new Header('Content-Type', "multipart/report; report-type={$reportType}")]),
            Body::fromString(''),
            $children
        );
    }

    /**
     * Le message d'origine, entier (message/rfc822) ou réduit à ses headers
     * (text/rfc822-headers, RFC 6522 §4) : renvoyer un gros message n'apprend rien de plus.
     */
    private static function original(Message $original, bool $headersOnly): Part
    {
        if ($original->startLine !== null) {
            throw new WriteException('Un avis de remise ou de lecture porte sur un email.');
        }
        $written = (new MessageWriter())->write($original);
        if ($headersOnly) {
            $written = substr($written, 0, (int) strpos($written, "\r\n\r\n") + 2);
        }
        $headers = [new Header('Content-Type', $headersOnly ? 'text/rfc822-headers' : 'message/rfc822')];
        if (preg_match('/[\x80-\xFF]/', $written)) {
            $headers[] = new Header('Content-Transfer-Encoding', '8bit');
        }

        return new Part(new HeaderBag($headers), Body::fromString($written));
    }
}
