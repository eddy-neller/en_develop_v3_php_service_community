<?php

declare(strict_types=1);

namespace App\Tests\Domain\ContactForm\Unit\Model;

use App\Domain\ContactForm\Event\ContactFormSubmittedEvent;
use App\Domain\ContactForm\Model\ContactFormMessage;
use App\Domain\ContactForm\ValueObject\ContactFormMessageId;
use App\Domain\ContactForm\ValueObject\MessageBody;
use App\Domain\ContactForm\ValueObject\SenderEmail;
use App\Domain\ContactForm\ValueObject\SenderName;
use App\Domain\ContactForm\ValueObject\Subject;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class ContactFormMessageTest extends TestCase
{
    private const string MESSAGE_ID = '550e8400-e29b-41d4-a716-446655440000';

    public function testSubmitCreatesTheMessage(): void
    {
        $now = new DateTimeImmutable('2026-12-22 10:00:00');

        $message = $this->submit($now);

        $this->assertTrue($message->getId()->equals(ContactFormMessageId::fromString(self::MESSAGE_ID)));
        $this->assertSame('Ada Lovelace', $message->getSenderName()->toString());
        $this->assertSame('ada@example.com', $message->getSenderEmail()->toString());
        $this->assertSame('Une question', $message->getSubject()->toString());
        $this->assertSame('Bonjour, une question sur le site.', $message->getBody()->toString());
        $this->assertSame($now, $message->getSubmittedAt());
    }

    public function testSubmitRecordsContactFormSubmittedEventWithTheMessage(): void
    {
        $now = new DateTimeImmutable('2026-12-22 10:00:00');

        $events = $this->submit($now)->getDomainEvents();

        $this->assertCount(1, $events);
        $this->assertInstanceOf(ContactFormSubmittedEvent::class, $events[0]);
        $this->assertTrue($events[0]->getContactFormMessageId()->equals(ContactFormMessageId::fromString(self::MESSAGE_ID)));
        $this->assertSame('Ada Lovelace', $events[0]->getSenderName()->toString());
        $this->assertSame('ada@example.com', $events[0]->getSenderEmail()->toString());
        $this->assertSame('Une question', $events[0]->getSubject()->toString());
        $this->assertSame('Bonjour, une question sur le site.', $events[0]->getBody()->toString());
        $this->assertSame(self::MESSAGE_ID, $events[0]->aggregateId());
        $this->assertSame($now, $events[0]->occurredOn());
        $this->assertSame('community.contact_form.submitted', $events[0]->eventName());
    }

    private function submit(DateTimeImmutable $now): ContactFormMessage
    {
        return ContactFormMessage::submit(
            id: ContactFormMessageId::fromString(self::MESSAGE_ID),
            senderName: SenderName::fromString('Ada Lovelace'),
            senderEmail: SenderEmail::fromString('ada@example.com'),
            subject: Subject::fromString('Une question'),
            body: MessageBody::fromString('Bonjour, une question sur le site.'),
            now: $now,
        );
    }
}
