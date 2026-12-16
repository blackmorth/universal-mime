<?php

declare(strict_types=1);

namespace UniversalMime\Wire\Header;

final class Charset
{
    /**
     * Converts to UTF-8. An unknown or missing charset leaves the octets intact:
     * they come from the network and must not make reading the message fail.
     */
    public static function toUtf8(string $value, ?string $charset): string
    {
        $normalized = strtolower($charset ?? '');

        if (\in_array($normalized, ['', 'utf-8', 'utf8', 'us-ascii'], true)) {
            return $value;
        }

        if (\function_exists('iconv')) {
            $converted = @iconv($normalized, 'UTF-8', $value);
            if ($converted !== false) {
                return $converted;
            }
        }

        if (\function_exists('mb_convert_encoding')) {
            try {
                $converted = mb_convert_encoding($value, 'UTF-8', $normalized);

                return \is_string($converted) ? $converted : $value;
            } catch (\ValueError) {
                return $value;
            }
        }

        return $value;
    }
}
