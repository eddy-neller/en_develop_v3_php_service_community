<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Unit\Symfony\Messenger\Event\Domain\Handler\ContactForm;

use App\Domain\ContactForm\Event\ContactFormSubmittedEvent;
use App\Domain\ContactForm\ValueObject\ContactFormMessageId;
use App\Domain\ContactForm\ValueObject\MessageBody;
use App\Domain\ContactForm\ValueObject\SenderEmail;
use App\Domain\ContactForm\ValueObject\SenderName;
use App\Domain\ContactForm\ValueObject\Subject;
use App\Infrastructure\Symfony\Messenger\Event\Domain\Handler\ContactForm\ForwardContactFormToNotificationHandler;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

final class ForwardContactFormToNotificationHandlerTest extends TestCase
{
    private const string MESSAGE_ID = '550e8400-e29b-41d4-a716-446655440000';

    public function testItLogsOnlyIdentifiersNeverThePersonalData(): void
    {
        $event = new ContactFormSubmittedEvent(
            ContactFormMessageId::fromString(self::MESSAGE_ID),
            SenderName::fromString('Ada Lovelace'),
            SenderEmail::fromString('ada@example.com'),
            Subject::fromString('Une question'),
            MessageBody::fromString('Bonjour, une question sur le site.'),
            new DateTimeImmutable('2026-12-22 10:00:00'),
        );

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())
            ->method('notice')
            ->with(
                'Contact form message not forwarded: no notification service yet',
                [
                    'event' => 'community.contact_form.submitted',
                    'event_id' => $event->eventId(),
                    'aggregate_id' => self::MESSAGE_ID,
                ],
            );

        new ForwardContactFormToNotificationHandler($logger)($event);
    }
}
