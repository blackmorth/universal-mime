<?php

declare(strict_types=1);

namespace UniversalMime\Tests\Security;

use PHPUnit\Framework\TestCase;
use UniversalMime\Security\OpensslFailure;

final class OpensslFailureTest extends TestCase
{
    public function testWithoutOpensslErrorTheReasonEndsTheMessage(): void
    {
        while (openssl_error_string() !== false) {
        }

        $this->assertSame('Signing failed.', OpensslFailure::because('Signing failed')->getMessage());
    }

    public function testTheLastOpensslErrorIsAddedAndTheQueueEmptied(): void
    {
        while (openssl_error_string() !== false) {
        }
        $this->assertFalse(@openssl_pkey_get_private('not a key'));
        $errors = [];
        while (($error = openssl_error_string()) !== false) {
            $errors[] = $error;
        }
        $this->assertNotSame([], $errors);
        // Fill the queue again: the read above emptied it.
        @openssl_pkey_get_private('not a key');

        $message = OpensslFailure::because('Signing failed')->getMessage();

        $this->assertSame('Signing failed: ' . end($errors), $message);
        $this->assertFalse(openssl_error_string());
    }
}
