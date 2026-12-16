<?php

declare(strict_types=1);

namespace UniversalMime\Benchmarks;

use UniversalMime\Model\Message;
use UniversalMime\Parser\Stream\ResourceStream;
use UniversalMime\UniversalMime;

/**
 * Reading and writing the RFC samples, to watch for regressions (composer bench).
 * Annotations rather than attributes: PhpBench is installed apart, it needs PHP 8.3.
 *
 * @BeforeMethods("load")
 * @Revs(20)
 * @Iterations(5)
 * @Warmup(1)
 * @OutputTimeUnit("milliseconds")
 */
final class ReadingBench
{
    private const SIP_MESSAGES_IN_STREAM = 2000;

    private string $sipStream = '';

    private string $sipMessage = '';

    private string $multipartEmail = '';

    private Message $parsedEmail;

    public function load(): void
    {
        $fixtures = __DIR__ . '/../tests/fixtures';
        $this->sipMessage = (string) file_get_contents($fixtures . '/rfc3261/24.2-f1.msg');
        $this->sipStream = str_repeat($this->sipMessage, self::SIP_MESSAGES_IN_STREAM);
        $this->multipartEmail = (string) file_get_contents($fixtures . '/rfc/rfc2557-9.2.eml');
        $this->parsedEmail = UniversalMime::parse($this->multipartEmail);
    }

    /** A stream of SIP messages read one after the other, as a trace analyser does. */
    public function benchSipStream(): void
    {
        $handle = fopen('php://memory', 'r+');
        if ($handle === false) {
            throw new \RuntimeException('php://memory');
        }
        fwrite($handle, $this->sipStream);
        rewind($handle);
        $stream = new ResourceStream($handle);
        while (!$stream->eof()) {
            UniversalMime::parse($stream);
        }
    }

    /** @Revs(2000) */
    public function benchSipMessage(): void
    {
        UniversalMime::parse($this->sipMessage);
    }

    /** @Revs(500) */
    public function benchMultipartEmail(): void
    {
        UniversalMime::parse($this->multipartEmail)->textContents();
    }

    /** @Revs(500) */
    public function benchWriteEmail(): void
    {
        UniversalMime::write($this->parsedEmail);
    }

    /**
     * One call is too short to time: a thousand lookups per revolution.
     *
     * @Revs(200)
     */
    public function benchHeaderLookups(): int
    {
        $headers = $this->parsedEmail->headers;
        $found = 0;
        for ($lookup = 0; $lookup < 250; $lookup++) {
            $found += \count([$headers->get('Content-Type'), $headers->get('Subject'), ...$headers->all('Received')])
                + ($headers->has('X-Missing') ? 1 : 0);
        }

        return $found;
    }
}
