<?php

declare(strict_types=1);

namespace UniversalMime\Security\Dkim;

final class SystemTxtRecordResolver implements TxtRecordResolver
{
    public function txtRecords(string $name): ?array
    {
        // The trailing dot stops the system from also trying its search domains.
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
