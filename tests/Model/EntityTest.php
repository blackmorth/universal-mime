<?php

declare(strict_types=1);

namespace UniversalMime\Tests\Model;

use PHPUnit\Framework\TestCase;
use UniversalMime\Model\Body;
use UniversalMime\Model\Entity;
use UniversalMime\Model\Header;
use UniversalMime\Model\HeaderBag;
use UniversalMime\Model\Message;
use UniversalMime\Model\Part;
use UniversalMime\UniversalMime;

final class EntityTest extends TestCase
{
    public function testMessageAndPartShareTheContract(): void
    {
        $message = UniversalMime::parse("Subject: s\r\nContent-Type: multipart/mixed; boundary=b\r\n\r\n--b\r\n\r\nun\r\n--b\r\n\r\ndeux\r\n--b--\r\n");
        $part = $message->content();

        foreach ([$message, $part] as $entity) {
            $this->assertInstanceOf(Entity::class, $entity);
            $this->assertSame('multipart/mixed', $entity->contentType()->mime());
            $this->assertSame(['un', 'deux'], array_map(static fn (Part $child): string => $child->body->contents(), $entity->bodyParts()));
        }
        $this->assertNull($part->headers()->get('subject'), 'content() ne garde que les headers du contenu');
        $this->assertSame($part, $part->content());
    }

    public function testAnEntityIsWrittenWhateverItsKind(): void
    {
        $part = new Part(new HeaderBag([new Header('Content-Type', 'text/plain')]), Body::fromString('x'));
        $message = new Message(null, new HeaderBag([new Header('Subject', 's')]), Body::fromString('x'));

        $this->assertStringEndsWith("\r\n\r\nx", UniversalMime::write($part));
        $this->assertStringStartsWith('Subject: s', UniversalMime::write($message));
        $this->assertSame([], $message->bodyParts());
    }
}
