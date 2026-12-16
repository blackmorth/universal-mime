<?php

declare(strict_types=1);

namespace UniversalMime\Tools\Fuzz;

use UniversalMime\Http\Http2Writer;
use UniversalMime\Http\Http3Writer;
use UniversalMime\UniversalMime;

/**
 * The samples mutated: the test fixtures, and their HTTP messages framed for HTTP/2 and HTTP/3.
 */
final class Corpus
{
    /** @var non-empty-list<string> */
    public readonly array $messages;

    /** @var non-empty-list<string> */
    public readonly array $http2Frames;

    /** @var non-empty-list<string> */
    public readonly array $http3Frames;

    public function __construct(string $fixtures)
    {
        $messages = [];
        foreach (glob($fixtures . '/*/*') ?: [] as $file) {
            if (is_file($file)) {
                $messages[] = (string) file_get_contents($file);
            }
        }

        $http = [
            "GET / HTTP/1.1\r\nHost: a\r\nCookie: x=1; y=2\r\n\r\n",
            "HTTP/1.1 200 OK\r\nContent-Type: text/html\r\nContent-Length: 5\r\n\r\nhello",
            "POST /f HTTP/1.1\r\nHost: b\r\nContent-Length: 3\r\n\r\nabc",
        ];
        foreach ($messages as $message) {
            try {
                if (UniversalMime::parse($message)->startLine?->protocol === 'HTTP') {
                    $http[] = $message;
                }
            } catch (\Throwable) {
            }
        }

        $this->messages = [...$http, ...$messages];
        $this->http2Frames = array_map(static fn(string $message): string => (new Http2Writer())->write(UniversalMime::parse($message), 1), $http);
        $this->http3Frames = array_map(static fn(string $message): string => (new Http3Writer())->write(UniversalMime::parse($message)), $http);
    }
}
