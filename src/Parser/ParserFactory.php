<?php

declare(strict_types=1);

namespace UniversalMime\Parser;

use UniversalMime\Encoding\Transfer\TransferEncodingRegistry;

final class ParserFactory
{
    public static function message(): MessageStreamParser
    {
        $headerParser = new HeaderParser();
        $registry = TransferEncodingRegistry::withDefaults();

        return new MessageStreamParser(
            new StartLineParser(),
            $headerParser,
            $registry,
            new MimeParser($headerParser, $registry)
        );
    }
}
