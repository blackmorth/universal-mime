<?php

declare(strict_types=1);

namespace UniversalMime\Tests\Visitor;

use PHPUnit\Framework\TestCase;
use UniversalMime\Http\Http2Reader;
use UniversalMime\Http\Http2Writer;
use UniversalMime\Model\Body;
use UniversalMime\Model\Header;
use UniversalMime\Model\HeaderBag;
use UniversalMime\Model\Message;
use UniversalMime\Model\Part;
use UniversalMime\Model\StartLine;
use UniversalMime\UniversalMime;
use UniversalMime\Visitor\DebugVisitor;
use UniversalMime\Visitor\DotGraphVisitor;
use UniversalMime\Visitor\JsonVisitor;
use UniversalMime\Visitor\MessageWalker;

final class MessageWalkerTest extends TestCase
{
    /** SDP de RFC 4566 § 5 */
    private const SDP = "v=0\r\no=jdoe 2890844526 2890842807 IN IP4 10.47.16.5\r\ns=SDP Seminar\r\n"
        . "c=IN IP4 224.2.17.12/127\r\nt=2873397496 2873404696\r\nm=audio 49170 RTP/AVP 0\r\n";

    public function testSipInviteWithSdp(): void
    {
        $json = $this->json($this->sipInvite())->toArray();

        $this->assertSame('INVITE', self::at($json, 'start_line', 'method'));
        $this->assertSame('application/sdp', self::at($json, 'content_type'));
        $this->assertSame(['size' => \strlen(self::SDP), 'encodings' => []], self::at($json, 'body'));
        $this->assertSame([], self::at($json, 'parts'));
    }

    public function testContentsAreOptIn(): void
    {
        $visitor = new JsonVisitor(withContents: true);
        (new MessageWalker())->walk($this->sipInvite(), $visitor);

        $this->assertSame(self::SDP, self::at($visitor->toArray(), 'body', 'content'));
        $this->assertStringNotContainsString('v=0', $this->json($this->sipInvite())->toJson());
    }

    public function testMhtmlTree(): void
    {
        $message = $this->fixture('rfc/rfc2557-9.2.eml');
        $json = $this->json($message)->toArray();

        $this->assertSame(['text/html', 'image/gif'], self::column($json, 'content_type'));
        $this->assertSame(['base64'], self::at($json, 'parts', 1, 'body', 'encodings'));
        $this->assertStringContainsString('Content-ID: <foo3@foo1@bar.net>', $this->dot($message));
        $this->assertStringContainsString("  partie image/gif\n", $this->debug($message));
    }

    public function testDeliveryStatusNotificationOpensReturnedMessage(): void
    {
        $message = $this->fixture('rfc/rfc3464-e2.eml');
        $json = $this->json($message)->toArray();

        $this->assertSame(['text/plain', 'message/delivery-status', 'message/rfc822'], self::column($json, 'content_type'));
        $this->assertSame('message', self::at($json, 'parts', 2, 'message', 'type'));
        $this->assertStringContainsString('[label="message joint"]', $this->dot($message));
    }

    public function testHttp2Trailers(): void
    {
        $sent = new Message(
            StartLine::response('HTTP', '2', 200, ''),
            new HeaderBag([new Header('content-type', 'application/grpc')]),
            Body::fromString('x'),
            trailers: new HeaderBag([new Header('Grpc-Status', '0')])
        );
        $message = (new Http2Reader())->feed((new Http2Writer())->write($sent, 1))[0]->message;
        $json = $this->json($message)->toArray();

        $this->assertSame(200, self::at($json, 'start_line', 'status_code'));
        $this->assertSame('0', self::at($json, 'trailers', 0, 'value'));
        $this->assertSame('grpc-status', self::at($json, 'trailers', 0, 'name'));
        $this->assertStringContainsString('trailer ', $this->debug($message));
    }

    public function testDotIsAcceptedByGraphviz(): void
    {
        if (!is_executable('/usr/bin/dot')) {
            $this->markTestSkipped('graphviz absent');
        }
        foreach (['rfc/rfc2557-9.2.eml', 'rfc/rfc3464-e2.eml'] as $name) {
            $process = proc_open(['/usr/bin/dot', '-Tsvg'], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes);
            $this->assertIsResource($process);
            fwrite($pipes[0], $this->dot($this->fixture($name)));
            fclose($pipes[0]);
            $svg = stream_get_contents($pipes[1]);
            $errors = stream_get_contents($pipes[2]);
            $this->assertSame(0, proc_close($process), (string) $errors);
            $this->assertStringContainsString('<svg', (string) $svg);
        }
    }

    public function testDepthIsBounded(): void
    {
        $part = new Part(new HeaderBag([]), Body::fromString('fond'));
        for ($level = 0; $level < 500; ++$level) {
            $part = new Part(new HeaderBag([new Header('Content-Type', 'multipart/mixed; boundary=b')]), Body::fromString(''), [$part]);
        }
        $counter = $this->counter();
        (new MessageWalker())->walk(new Message(null, new HeaderBag([]), Body::fromString(''), [$part]), $counter);

        $this->assertSame(MessageWalker::MAX_DEPTH, $counter->parts);
    }

    public function testNestedRfc822IsBounded(): void
    {
        $raw = "Subject: fond\r\n\r\nfin";
        for ($level = 0; $level < 200; ++$level) {
            $raw = "Content-Type: message/rfc822\r\n\r\n{$raw}";
        }
        $counter = $this->counter();
        (new MessageWalker())->walk(UniversalMime::parse($raw), $counter);

        $this->assertSame(MessageWalker::MAX_DEPTH + 1, $counter->messages);
    }

    public function testEmbeddedMessagesCanStayClosed(): void
    {
        $counter = $this->counter();
        (new MessageWalker(openEmbedded: false))->walk($this->fixture('rfc/rfc3464-e2.eml'), $counter);

        $this->assertSame(1, $counter->messages);
    }

    /** Valeur au bout d'un chemin de clés dans la sortie JSON, null si le chemin n'existe pas. */
    private static function at(mixed $node, string|int ...$path): mixed
    {
        foreach ($path as $key) {
            if (!\is_array($node) || !\array_key_exists($key, $node)) {
                return null;
            }
            $node = $node[$key];
        }

        return $node;
    }

    /** @return list<mixed> */
    private static function column(mixed $json, string $key): array
    {
        $parts = self::at($json, 'parts');

        return \is_array($parts) ? array_values(array_map(static fn (mixed $part): mixed => self::at($part, $key), $parts)) : [];
    }

    private function sipInvite(): Message
    {
        return UniversalMime::parse("INVITE sip:bob@biloxi.com SIP/2.0\r\nVia: SIP/2.0/UDP pc33.atlanta.com;branch=z9hG4bKnashds8\r\n"
            . "To: Bob <sip:bob@biloxi.com>\r\nFrom: Alice <sip:alice@atlanta.com>;tag=1928301774\r\nCall-ID: a84b4c76e66710\r\n"
            . "CSeq: 314159 INVITE\r\nContent-Type: application/sdp\r\nContent-Length: " . \strlen(self::SDP) . "\r\n\r\n" . self::SDP);
    }

    private function fixture(string $name): Message
    {
        return UniversalMime::parse((string) file_get_contents(__DIR__ . "/../fixtures/{$name}"));
    }

    private function json(Message $message): JsonVisitor
    {
        $visitor = new JsonVisitor();
        (new MessageWalker())->walk($message, $visitor);

        return $visitor;
    }

    private function dot(Message $message): string
    {
        $visitor = new DotGraphVisitor();
        (new MessageWalker())->walk($message, $visitor);

        return $visitor->toDot();
    }

    private function debug(Message $message): string
    {
        $visitor = new DebugVisitor();
        (new MessageWalker())->walk($message, $visitor);

        return $visitor->toText();
    }

    private function counter(): CountingVisitor
    {
        return new CountingVisitor();
    }
}
