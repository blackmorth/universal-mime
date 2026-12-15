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
     * Champ "type; valeur" (address-type, mta-name-type…) : "rfc822" ou "dns" par défaut,
     * "utf-8" pour une adresse internationalisée (RFC 6533 §3).
     */
    public static function typed(string $value, string $defaultType): string
    {
        if (preg_match('/^[A-Za-z0-9-]+\s*;/', $value)) {
            return $value;
        }
        if ($defaultType === 'rfc822' && self::isInternational($value)) {
            $defaultType = 'utf-8';
        }

        return "{$defaultType}; {$value}";
    }

    public static function isInternational(string $value): bool
    {
        return (bool) preg_match('/[\x80-\xFF]/', $value);
    }

    /**
     * La partie pour les machines : blocs de champs séparés par une ligne vide (RFC 3464 §2.1,
     * RFC 8098 §3.1). Un champ en UTF-8 fait passer au type "global" (RFC 6533 §6), où
     * l'UTF-8 s'écrit tel quel au lieu d'être encodé.
     *
     * @param string $type "delivery-status" ou "disposition-notification"
     * @param list<list<Header>> $blocks
     */
    public static function machineReadable(string $type, array $blocks): Part
    {
        $global = false;
        foreach ($blocks as $fields) {
            foreach ($fields as $field) {
                $global = $global || self::isInternational($field->value);
            }
        }
        $writer = new HeaderWriter();
        $body = implode("\r\n", array_map(
            static fn (array $fields): string => $writer->write(new HeaderBag($fields), !$global),
            $blocks
        ));
        $headers = [new Header('Content-Type', $global ? "message/global-{$type}" : "message/{$type}")];
        if ($global) {
            $headers[] = new Header('Content-Transfer-Encoding', '8bit');
        }

        return new Part(new HeaderBag($headers), Body::fromString($body));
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
        // RFC 6533 §6.3 et RFC 6532 §3.7 : un original aux headers UTF-8 voyage en "global".
        $global = self::isInternational(substr($written, 0, (int) strpos($written, "\r\n\r\n")));
        $type = match (true) {
            $headersOnly && $global => 'message/global-headers',
            $headersOnly => 'text/rfc822-headers',
            $global => 'message/global',
            default => 'message/rfc822',
        };
        $headers = [new Header('Content-Type', $type)];
        if (self::isInternational($written)) {
            $headers[] = new Header('Content-Transfer-Encoding', '8bit');
        }

        return new Part(new HeaderBag($headers), Body::fromString($written));
    }
}
