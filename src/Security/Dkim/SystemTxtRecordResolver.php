<?php

declare(strict_types=1);

namespace UniversalMime\Security\Dkim;

final class SystemTxtRecordResolver implements TxtRecordResolver
{
    public function txtRecords(string $name): ?array
    {
        // Le point final évite que le système n'essaie aussi ses domaines de recherche.
        $records = @dns_get_record($name . '.', DNS_TXT);
        if ($records === false) {
            return null;
        }

        $texts = [];
        foreach ($records as $record) {
            if (isset($record['txt']) && \is_string($record['txt'])) {
                $texts[] = $record['txt'];
            }
        }

        return $texts;
    }
}
