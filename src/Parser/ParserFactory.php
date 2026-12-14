<?php

declare(strict_types=1);

namespace UniversalMime\Parser;

use UniversalMime\Encoding\Transfer\TransferDecoderProvider;
use UniversalMime\Encoding\Transfer\TransferEncodingRegistry;

final class ParserFactory
{
    /**
     * @param ?TransferDecoderProvider $decoders pour ajouter des encodages (brotli, zstd…)
     */
    public static function message(?TransferDecoderProvider $decoders = null): MessageStreamParser
    {
        $headerParser = new HeaderParser();
        $decoders ??= TransferEncodingRegistry::withDefaults();

        return new MessageStreamParser(
            new StartLineParser(),
            $headerParser,
            $decoders,
            new MimeParser($headerParser, $decoders)
        );
    }

    public static function embedded(?TransferDecoderProvider $decoders = null): EmbeddedMessageParser
    {
        $headerParser = new HeaderParser();
        $decoders ??= TransferEncodingRegistry::withDefaults();

        return new EmbeddedMessageParser(
            self::message($decoders),
            $headerParser,
            new MimeParser($headerParser, $decoders)
        );
    }
}
