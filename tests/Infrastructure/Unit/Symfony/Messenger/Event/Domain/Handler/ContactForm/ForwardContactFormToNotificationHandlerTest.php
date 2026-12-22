<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Unit\Symfony\Messenger\Event\Domain\Handler\ContactForm;

use App\Domain\ContactForm\Event\ContactFormSubmittedEvent;
use App\Domain\ContactForm\ValueObject\ContactFormMessageId;
use App\Domain\ContactForm\ValueObject\MessageBody;
use App\Domain\ContactForm\ValueObject\SenderEmail;
use App\Domain\ContactForm\ValueObject\SenderName;
use App\Domain\ContactForm\ValueObject\Subject;
use App\Infrastructure\Adapter\Notification\ContactForm\ContactFormNotificationPublisherInterface;
use App\Infrastructure\Symfony\Messenger\Event\Domain\Handler\ContactForm\ForwardContactFormToNotificationHandler;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ForwardContactFormToNotificationHandlerTest extends TestCase
{
    public function testItHandsTheEventToThePublisher(): void
    {
        $event = $this->event();

        $publisher = $this->createMock(ContactFormNotificationPublisherInterface::class);
        $publisher->expects($this->once())->method('publish')->with($this->identicalTo($event));

        new ForwardContactFormToNotificationHandler($publisher)($event);
    }

    /**
     * Une transmission qui échoue doit remonter : c'est ce qui laisse le message dans l'outbox
     * pour que Messenger le retente.
     */
    public function testAFailedForwardIsNotSwallowed(): void
    {
        $publisher = $this->createStub(ContactFormNotificationPublisherInterface::class);
        $publisher->method('publish')->willThrowException(new RuntimeException('bus unreachable'));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('bus unreachable');

        new ForwardContactFormToNotificationHandler($publisher)($this->event());
    }

    private function event(): ContactFormSubmittedEvent
    {
        return new ContactFormSubmittedEvent(
            ContactFormMessageId::fromString('550e8400-e29b-41d4-a716-446655440000'),
            SenderName::fromString('Ada Lovelace'),
            SenderEmail::fromString('ada@example.com'),
            Subject::fromString('Une question'),
            MessageBody::fromString('Bonjour, une question sur le site.'),
            new DateTimeImmutable('2026-12-22 10:00:00'),
        );
    }
}
