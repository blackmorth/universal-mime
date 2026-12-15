<?php

declare(strict_types=1);

namespace UniversalMime\Tests\Report;

use PHPUnit\Framework\TestCase;
use UniversalMime\Email\Email;
use UniversalMime\Exception\WriteException;
use UniversalMime\Model\Message;
use UniversalMime\Report\DeliveryStatusNotification;
use UniversalMime\Report\DispositionNotification;
use UniversalMime\Report\RecipientDeliveryStatus;
use UniversalMime\UniversalMime;

/** Écriture des avis de remise (RFC 3464) et de lecture (RFC 8098), relus par notre lecteur. */
final class NotificationTest extends TestCase
{
    public function testDeliveryStatusNotificationIsReadBack(): void
    {
        $original = $this->original();
        $dsn = new DeliveryStatusNotification('mx.example.net', [
            new RecipientDeliveryStatus('inconnu@example.org', 'failed', '5.1.1', '550 5.1.1 User unknown', 'mx.example.org'),
            new RecipientDeliveryStatus('rfc822; lent@example.org', 'delayed', '4.4.1', lastAttemptDate: new \DateTimeImmutable('2026-12-15 10:00:00 +0100')),
        ], "Votre message n'a pas pu être remis.", $original, arrivalDate: new \DateTimeImmutable('2026-12-15 09:58:00 +0100'));

        $received = $this->send($dsn->toPart());
        $status = UniversalMime::open($received->parts[1]);

        $this->assertSame('multipart/report', $received->contentType()->mime());
        $this->assertSame('delivery-status', $received->contentType()->getParam('report-type')?->value);
        $this->assertSame("Votre message n'a pas pu être remis.", $received->parts[0]->textContents());
        $this->assertInstanceOf(Message::class, $status);
        $this->assertSame('dns; mx.example.net', $status->headers->get('Reporting-MTA')?->value);
        $this->assertSame('Tue, 15 Dec 2026 09:58:00 +0100', $status->headers->get('Arrival-Date')?->value);
        $this->assertSame(['rfc822; inconnu@example.org', 'rfc822; lent@example.org'], array_map(
            static fn ($r): ?string => $r->headers->get('Final-Recipient')?->value,
            $status->parts
        ));
        $this->assertSame('smtp; 550 5.1.1 User unknown', $status->parts[0]->headers->get('Diagnostic-Code')?->value);
        $this->assertSame('dns; mx.example.org', $status->parts[0]->headers->get('Remote-MTA')?->value);
        $this->assertSame('4.4.1', $status->parts[1]->headers->get('Status')?->value);
        $this->assertSame('text/rfc822-headers', $received->parts[2]->contentType()->mime());
        $this->assertStringContainsString('Subject: Devis', $received->parts[2]->body->contents());
        $this->assertStringNotContainsString('Corps du devis', $received->parts[2]->body->contents());
    }

    public function testWholeOriginalCanBeAttached(): void
    {
        $dsn = new DeliveryStatusNotification('mx.example.net', [new RecipientDeliveryStatus('a@example.org', 'delivered', '2.0.0')], 'Remis.', $this->original(), headersOnly: false);

        $original = UniversalMime::open($this->send($dsn->toPart())->parts[2]);

        $this->assertInstanceOf(Message::class, $original);
        $this->assertSame('Devis', $original->headers->get('Subject')?->value);
    }

    /** RFC 6533 §3 et §6 : une adresse internationalisée fait passer l'avis en "global". */
    public function testInternationalRecipientUsesGlobalDeliveryStatus(): void
    {
        $dsn = new DeliveryStatusNotification('mx.example.net', [new RecipientDeliveryStatus('jöran@exämple.org', 'failed', '5.1.1')], 'Échec.');

        $received = $this->send($dsn->toPart());
        $status = UniversalMime::open($received->parts[1]);

        $this->assertSame('message/global-delivery-status', $received->parts[1]->contentType()->mime());
        $this->assertInstanceOf(Message::class, $status);
        $this->assertSame('utf-8; jöran@exämple.org', $status->parts[0]->headers->get('Final-Recipient')?->value);
        $this->assertStringContainsString("Final-Recipient: utf-8; jöran@exämple.org\r\n", $received->parts[1]->body->contents());
    }

    public function testInvalidStatusIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new RecipientDeliveryStatus('a@example.org', 'failed', '550');
    }

    public function testDispositionNotificationAnswersTheOriginal(): void
    {
        $mdn = DispositionNotification::answering($this->original(), 'b@example.org', 'Votre message a été affiché.');

        $received = $this->send($mdn->toPart());
        $notification = UniversalMime::open($received->parts[1]);

        $this->assertSame('disposition-notification', $received->contentType()->getParam('report-type')?->value);
        $this->assertInstanceOf(Message::class, $notification);
        $this->assertSame('rfc822; b@example.org', $notification->headers->get('Final-Recipient')?->value);
        $this->assertSame('<devis-42@example.com>', $notification->headers->get('Original-Message-ID')?->value);
        $this->assertSame('manual-action/MDN-sent-manually; displayed', $notification->headers->get('Disposition')?->value);
    }

    public function testDispositionNotificationNeedsARequest(): void
    {
        $original = (new Email())->from('a@example.com')->to('b@example.org')->subject('s')->text('x')->toMessage();

        $this->expectException(WriteException::class);
        DispositionNotification::answering($original, 'b@example.org', 'lu');
    }

    private function original(): Message
    {
        return (new Email())->from('a@example.com')->to('b@example.org')->subject('Devis')
            ->messageId('devis-42@example.com')->header('Disposition-Notification-To', 'a@example.com')
            ->text('Corps du devis')->toMessage();
    }

    private function send(\UniversalMime\Model\Part $report): Message
    {
        $message = (new Email())->from('postmaster@example.net')->to('a@example.com')->subject('Avis')->toMessage()
            ->withReplacedContent($report);

        return UniversalMime::parse(UniversalMime::write($message));
    }
}
