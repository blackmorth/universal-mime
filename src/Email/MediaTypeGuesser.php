<?php

declare(strict_types=1);

namespace UniversalMime\Email;

use UniversalMime\Attributes\RFC;

/**
 * Devine le type d'un fichier. L'extension passe avant le contenu : un .docx est un zip
 * et un .csv du texte, que l'examen des octets ne distingue pas.
 */
#[RFC([
    ['6838', 'Media Type Specifications and Registration Procedures'],
])]
final class MediaTypeGuesser
{
    /** Assez pour que fileinfo reconnaisse le format. */
    private const SNIFFED_BYTES = 65536;

    /** Types enregistrés plus récents que ceux du mime.types d'Apache, ou plus usuels. */
    private const PREFERRED = [
        '7z' => 'application/x-7z-compressed',
        'aac' => 'audio/aac',
        'avi' => 'video/x-msvideo',
        'avif' => 'image/avif',
        'bmp' => 'image/bmp',
        'bz2' => 'application/x-bzip2',
        'css' => 'text/css',
        'csv' => 'text/csv',
        'doc' => 'application/msword',
        'docm' => 'application/vnd.ms-word.document.macroEnabled.12',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'dotx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.template',
        'eml' => 'message/rfc822',
        'eps' => 'application/postscript',
        'epub' => 'application/epub+zip',
        'flac' => 'audio/flac',
        'gif' => 'image/gif',
        'gpx' => 'application/gpx+xml',
        'gz' => 'application/gzip',
        'heic' => 'image/heic',
        'htm' => 'text/html',
        'html' => 'text/html',
        'ico' => 'image/vnd.microsoft.icon',
        'ics' => 'text/calendar',
        'jpeg' => 'image/jpeg',
        'jpg' => 'image/jpeg',
        'js' => 'text/javascript',
        'json' => 'application/json',
        'jxl' => 'image/jxl',
        'm4a' => 'audio/mp4',
        'md' => 'text/markdown',
        'mkv' => 'video/matroska',
        'mov' => 'video/quicktime',
        'mp3' => 'audio/mpeg',
        'mp4' => 'video/mp4',
        'mpeg' => 'video/mpeg',
        'msg' => 'application/vnd.ms-outlook',
        'odp' => 'application/vnd.oasis.opendocument.presentation',
        'ods' => 'application/vnd.oasis.opendocument.spreadsheet',
        'odt' => 'application/vnd.oasis.opendocument.text',
        'oga' => 'audio/ogg',
        'ogg' => 'audio/ogg',
        'ogv' => 'video/ogg',
        'otf' => 'font/otf',
        'pdf' => 'application/pdf',
        'png' => 'image/png',
        'ppt' => 'application/vnd.ms-powerpoint',
        'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
        'ps' => 'application/postscript',
        'rar' => 'application/vnd.rar',
        'rtf' => 'application/rtf',
        'svg' => 'image/svg+xml',
        'tar' => 'application/x-tar',
        'tif' => 'image/tiff',
        'tiff' => 'image/tiff',
        'ttf' => 'font/ttf',
        'txt' => 'text/plain',
        'vcf' => 'text/vcard',
        'wav' => 'audio/x-wav',
        'weba' => 'audio/webm',
        'webm' => 'video/webm',
        'webp' => 'image/webp',
        'woff' => 'font/woff',
        'woff2' => 'font/woff2',
        'xls' => 'application/vnd.ms-excel',
        'xlsm' => 'application/vnd.ms-excel.sheet.macroEnabled.12',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'xml' => 'application/xml',
        'yaml' => 'application/yaml',
        'yml' => 'application/yaml',
        'zip' => 'application/zip',
    ];

    /**
     * @return string valeur de Content-Type, avec le charset d'un texte en UTF-8
     */
    public static function guess(string $filename, string $contents): string
    {
        return self::typed(self::byExtension($filename) ?? self::fromContents($contents), $contents);
    }

    private static function byExtension(string $filename): ?string
    {
        $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));

        return self::PREFERRED[$extension] ?? MediaTypes::BY_EXTENSION[$extension] ?? null;
    }

    /** Sans charset, un texte est réputé être en us-ascii (RFC 2046 §4.1.2). */
    private static function typed(string $type, string $text): string
    {
        return str_starts_with($type, 'text/') && preg_match('//u', $text) ? "{$type}; charset=utf-8" : $type;
    }

    /**
     * Comme guess(), d'après le nom et les premiers octets du fichier seulement.
     */
    public static function guessFile(string $path, string $filename): string
    {
        $head = @file_get_contents($path, false, null, 0, self::SNIFFED_BYTES) ?: '';
        // Le dernier caractère a pu être coupé : il ne doit pas faire croire à un texte non UTF-8.
        $complete = preg_replace('/[\xC0-\xF7][\x80-\xBF]{0,2}$/D', '', $head) ?? $head;

        return self::typed(self::byExtension($filename) ?? self::fromContents($head), $complete);
    }

    private static function fromContents(string $contents): string
    {
        if ($contents === '' || !class_exists(\finfo::class)) {
            return 'application/octet-stream';
        }

        $type = (new \finfo(FILEINFO_MIME_TYPE))->buffer($contents);

        // Un type composé mal deviné rendrait le message illisible.
        return $type === false || preg_match('/^(?:message|multipart)\//', $type) ? 'application/octet-stream' : $type;
    }
}
