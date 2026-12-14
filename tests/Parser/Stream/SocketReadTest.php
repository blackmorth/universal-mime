<?php

declare(strict_types=1);

namespace UniversalMime\Tests\Parser\Stream;

use PHPUnit\Framework\TestCase;
use UniversalMime\Parser\Stream\ResourceStream;
use UniversalMime\UniversalMime;

/**
 * Une connexion persistante reste ouverte après le message : lire un octet de trop bloque.
 */
final class SocketReadTest extends TestCase
{
    public function testReadsConsecutiveMessagesOnOpenConnection(): void
    {
        [$client, $server] = $this->connection();
        fwrite($client, "POST /a HTTP/1.1\r\nContent-Length: 5\r\n\r\nhello");

        $stream = new ResourceStream($server);
        $this->assertSame('hello', UniversalMime::parse($stream)->body?->contents());

        fwrite($client, "POST /b HTTP/1.1\r\nTransfer-Encoding: chunked\r\n"
            . "Content-Type: multipart/mixed; boundary=b\r\n\r\n"
            . "1C\r\n--b\r\n\r\nun\r\n--b--\r\népilogue\r\n0\r\n\r\n");
        $second = UniversalMime::parse($stream);
        $this->assertSame('/b', $second->startLine?->target);
        $this->assertSame('un', $second->parts[0]->body->contents());

        fwrite($client, "GET /c HTTP/1.1\r\nContent-Length: 0\r\n\r\n");
        $this->assertSame('/c', UniversalMime::parse($stream)->startLine?->target);
    }

    public function testTimeoutIsAnErrorNotAnEmptyBody(): void
    {
        [$client, $server] = $this->connection();
        stream_set_timeout($server, 0, 50_000);
        fwrite($client, "POST / HTTP/1.1\r\nContent-Length: 5\r\n\r\nhe");
        $message = UniversalMime::parse(new ResourceStream($server));

        $this->expectExceptionMessage('Délai de lecture du flux dépassé.');
        $message->body?->contents();
    }

    /**
     * @return array{resource, resource}
     */
    private function connection(): array
    {
        $pair = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, 0);
        self::assertIsArray($pair);
        stream_set_timeout($pair[1], 2);

        return [$pair[0], $pair[1]];
    }
}
