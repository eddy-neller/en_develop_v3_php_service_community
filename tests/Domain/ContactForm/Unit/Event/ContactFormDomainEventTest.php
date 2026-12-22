<?php

declare(strict_types=1);

namespace App\Tests\Domain\ContactForm\Unit\Event;

use App\Domain\ContactForm\Event\ContactFormSubmittedEvent;
use App\Domain\ContactForm\ValueObject\ContactFormMessageId;
use App\Domain\ContactForm\ValueObject\MessageBody;
use App\Domain\ContactForm\ValueObject\SenderEmail;
use App\Domain\ContactForm\ValueObject\SenderName;
use App\Domain\ContactForm\ValueObject\Subject;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

/**
 * Le contrat de l'événement du formulaire de contact : il désigne le message, porte l'instant du
 * fait, garde son nom, et chaque instance a son propre `eventId` — la clé de déduplication que le
 * futur service Notification recevra.
 */
final class ContactFormDomainEventTest extends TestCase
{
    private const string AGGREGATE_ID = '550e8400-e29b-41d4-a716-446655440051';

    public function testSubmittedEventDescribesTheFactOfItsMessage(): void
    {
        $messageId = ContactFormMessageId::fromString(self::AGGREGATE_ID);
        $occurredOn = new DateTimeImmutable('2026-12-22 10:00:00');

        $event = $this->event($messageId, $occurredOn);

        $this->assertSame($messageId, $event->getContactFormMessageId());
        $this->assertSame(self::AGGREGATE_ID, $event->aggregateId());
        $this->assertSame($occurredOn, $event->occurredOn());
        $this->assertSame('community.contact_form.submitted', $event->eventName());
        $this->assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $event->eventId());
    }

    public function testEachEventHasItsOwnEventId(): void
    {
        $messageId = ContactFormMessageId::fromString(self::AGGREGATE_ID);
        $occurredOn = new DateTimeImmutable('2026-12-22 10:00:00');

        $this->assertNotSame(
            $this->event($messageId, $occurredOn)->eventId(),
            $this->event($messageId, $occurredOn)->eventId(),
        );
    }

    private function event(ContactFormMessageId $messageId, DateTimeImmutable $occurredOn): ContactFormSubmittedEvent
    {
        return new ContactFormSubmittedEvent(
            $messageId,
            SenderName::fromString('Ada Lovelace'),
            SenderEmail::fromString('ada@example.com'),
            Subject::fromString('Une question'),
            MessageBody::fromString('Bonjour, une question sur le site.'),
            $occurredOn,
        );
    }
}
