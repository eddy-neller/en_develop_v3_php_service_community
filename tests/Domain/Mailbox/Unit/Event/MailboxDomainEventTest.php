<?php

declare(strict_types=1);

namespace App\Tests\Domain\Mailbox\Unit\Event;

use App\Domain\Mailbox\Event\MailboxDomainEventInterface;
use App\Domain\Mailbox\Event\MessageDeliveredEvent;
use App\Domain\Mailbox\Event\MessageSentEvent;
use App\Domain\Mailbox\Event\ReceivedMessageDeletedEvent;
use App\Domain\Mailbox\Event\ReceivedMessageStateChangedEvent;
use App\Domain\Mailbox\ValueObject\MessageId;
use App\Domain\Mailbox\ValueObject\ReceivedMessageId;
use Closure;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Le contrat commun des événements du module Mailbox : chacun désigne le message, ou la copie, qui
 * l'a émis, porte l'instant du fait et garde son nom — l'outbox s'appuie dessus. Aucun ne porte le
 * sujet ni le corps : un message privé ne voyage pas.
 *
 * Les événements sont construits dans le test, pas dans le fournisseur : PHPUnit ne mesure pas
 * la couverture pendant un `#[DataProvider]` (docs/coverage.md).
 */
final class MailboxDomainEventTest extends TestCase
{
    private const string AGGREGATE_ID = '550e8400-e29b-41d4-a716-446655440043';

    /**
     * @param Closure(string, DateTimeImmutable): MailboxDomainEventInterface $factory
     */
    #[DataProvider('events')]
    public function testEventDescribesTheFactOfItsMessage(Closure $factory, string $expectedName): void
    {
        $occurredOn = new DateTimeImmutable('2026-12-21 10:00:00');

        $event = $factory(self::AGGREGATE_ID, $occurredOn);

        $this->assertSame(self::AGGREGATE_ID, $event->aggregateId());
        $this->assertSame($occurredOn, $event->occurredOn());
        $this->assertSame($expectedName, $event->eventName());
        $this->assertNotSame('', $event->eventId());
    }

    /**
     * @return iterable<string, array{Closure(string, DateTimeImmutable): MailboxDomainEventInterface, string}>
     */
    public static function events(): iterable
    {
        yield 'delivered' => [static fn (string $id, DateTimeImmutable $at): MailboxDomainEventInterface => new MessageDeliveredEvent(ReceivedMessageId::fromString($id), $at), 'community.mailbox.message_delivered'];
        yield 'deleted' => [static fn (string $id, DateTimeImmutable $at): MailboxDomainEventInterface => new ReceivedMessageDeletedEvent(ReceivedMessageId::fromString($id), $at), 'community.mailbox.received_message_deleted'];
        yield 'sent' => [static fn (string $id, DateTimeImmutable $at): MailboxDomainEventInterface => new MessageSentEvent(MessageId::fromString($id), $at), 'community.mailbox.message_sent'];
        yield 'state changed' => [static fn (string $id, DateTimeImmutable $at): MailboxDomainEventInterface => new ReceivedMessageStateChangedEvent(ReceivedMessageId::fromString($id), $at), 'community.mailbox.received_message_state_changed'];
    }

    public function testEventsNameTheirMessage(): void
    {
        $at = new DateTimeImmutable('2026-12-21 10:00:00');
        $received = ReceivedMessageId::fromString(self::AGGREGATE_ID);
        $message = MessageId::fromString(self::AGGREGATE_ID);

        $this->assertSame($message, new MessageSentEvent($message, $at)->getMessageId());
        $this->assertSame($received, new MessageDeliveredEvent($received, $at)->getReceivedMessageId());
        $this->assertSame($received, new ReceivedMessageStateChangedEvent($received, $at)->getReceivedMessageId());
        $this->assertSame($received, new ReceivedMessageDeletedEvent($received, $at)->getReceivedMessageId());
    }
}
