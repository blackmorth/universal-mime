<?php

/**
 * Régénère src/Email/MediaTypes.php depuis le fichier mime.types d'Apache httpd (domaine public) :
 *   php tools/generate-media-types.php https://raw.githubusercontent.com/apache/httpd/trunk/docs/conf/mime.types
 * Les choix de MediaTypeGuesser::PREFERRED passent avant cette table.
 */

declare(strict_types=1);

$source = $argv[1] ?? exit("Usage : php tools/generate-media-types.php <chemin ou URL de mime.types>\n");
$lines = file($source, FILE_IGNORE_NEW_LINES) ?: exit("Lecture impossible : {$source}\n");

$byExtension = [];
foreach ($lines as $line) {
    $fields = preg_split('/\s+/', trim($line)) ?: [];
    if (\count($fields) < 2 || $fields[0][0] === '#' || str_starts_with($fields[0], 'multipart/')) {
        continue;
    }
    foreach (\array_slice($fields, 1) as $extension) {
        $byExtension[strtolower($extension)] ??= strtolower($fields[0]);
    }
}
ksort($byExtension, SORT_STRING);

$entries = '';
foreach ($byExtension as $extension => $type) {
    $entries .= '        ' . var_export((string) $extension, true) . ' => ' . var_export($type, true) . ",\n";
}

file_put_contents(__DIR__ . '/../src/Email/MediaTypes.php', <<<PHP
<?php

declare(strict_types=1);

namespace UniversalMime\Email;

/**
 * Extension => type, généré par tools/generate-media-types.php depuis le mime.types d'Apache
 * httpd (domaine public). Ne pas modifier à la main : régénérer.
 *
 * @internal
 */
final class MediaTypes
{
    public const BY_EXTENSION = [
{$entries}    ];
}

PHP);
echo \count($byExtension), " extensions\n";
