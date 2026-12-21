<?php

declare(strict_types=1);

namespace App\Tests\Domain\Mailbox\Unit\Model;

use App\Domain\Mailbox\Event\MessageDeliveredEvent;
use App\Domain\Mailbox\Event\ReceivedMessageDeletedEvent;
use App\Domain\Mailbox\Event\ReceivedMessageStateChangedEvent;
use App\Domain\Mailbox\Exception\MailboxFullException;
use App\Domain\Mailbox\Exception\MessageNotFoundException;
use App\Domain\Mailbox\Model\ReceivedMessage;
use App\Domain\Mailbox\ValueObject\MemberId;
use App\Domain\Mailbox\ValueObject\MessageId;
use App\Domain\Mailbox\ValueObject\ReceivedMessageId;
use App\Domain\Mailbox\ValueObject\ReceivedMessageState;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class ReceivedMessageTest extends TestCase
{
    private const string RECEIVED_ID = '880e8400-e29b-41d4-a716-446655440001';

    private const string MESSAGE_ID = '770e8400-e29b-41d4-a716-446655440001';

    private const string RECIPIENT = '550e8400-e29b-41d4-a716-446655440022';

    private const string OTHER = '550e8400-e29b-41d4-a716-446655440033';

    public function testDeliverPutsAnUnreadCopyInTheMailbox(): void
    {
        $now = new DateTimeImmutable('2026-12-21 10:00:00');

        $received = $this->deliver(ReceivedMessage::MAX_UNREAD - 1, ReceivedMessage::MAX_STORED - 1, $now);

        $this->assertSame(self::RECEIVED_ID, $received->getId()->toString());
        $this->assertSame(self::MESSAGE_ID, $received->getMessageId()->toString());
        $this->assertSame(self::RECIPIENT, $received->getRecipientId()->toString());
        $this->assertSame(ReceivedMessageState::Unread, $received->getState());
        $this->assertSame($now, $received->getCreatedAt());
        $this->assertSame($now, $received->getUpdatedAt());

        $events = $received->releaseEvents();
        $this->assertCount(1, $events);
        $this->assertInstanceOf(MessageDeliveredEvent::class, $events[0]);
    }

    public function testDeliverRefusesAMailboxWithTooManyUnreadMessages(): void
    {
        $this->expectException(MailboxFullException::class);
        $this->expectExceptionMessage('"alice" already has 80 unread messages.');

        $this->deliver(ReceivedMessage::MAX_UNREAD, 100);
    }

    public function testDeliverRefusesAFullMailbox(): void
    {
        $this->expectException(MailboxFullException::class);
        $this->expectExceptionMessage('The mailbox of "alice" is full (2000 messages).');

        $this->deliver(0, ReceivedMessage::MAX_STORED);
    }

    public function testChangeStateByTheRecipient(): void
    {
        $later = new DateTimeImmutable('2026-12-22 10:00:00');
        $received = $this->reconstitute();

        $received->changeState(MemberId::fromString(self::RECIPIENT), ReceivedMessageState::Archived, $later);

        $this->assertSame(ReceivedMessageState::Archived, $received->getState());
        $this->assertSame($later, $received->getUpdatedAt());

        $events = $received->releaseEvents();
        $this->assertCount(1, $events);
        $this->assertInstanceOf(ReceivedMessageStateChangedEvent::class, $events[0]);
    }

    public function testChangeStateToTheSameStateChangesNothing(): void
    {
        $received = $this->reconstitute();

        $received->changeState(MemberId::fromString(self::RECIPIENT), ReceivedMessageState::Read, new DateTimeImmutable('2026-12-22 10:00:00'));

        $this->assertSame('2026-12-21 10:00:00', $received->getUpdatedAt()->format('Y-m-d H:i:s'));
        $this->assertSame([], $received->releaseEvents());
    }

    public function testChangeStateIsNotFoundForAnotherMember(): void
    {
        $received = $this->reconstitute();

        $this->expectException(MessageNotFoundException::class);

        $received->changeState(MemberId::fromString(self::OTHER), ReceivedMessageState::Archived, new DateTimeImmutable());
    }

    public function testOnlyItsRecipientSeesTheCopy(): void
    {
        $received = $this->reconstitute();

        $received->assertReceivedBy(MemberId::fromString(self::RECIPIENT));

        $this->expectException(MessageNotFoundException::class);

        $received->assertReceivedBy(MemberId::fromString(self::OTHER));
    }

    public function testDeleteRecordsTheFact(): void
    {
        $received = $this->reconstitute();

        $received->delete(new DateTimeImmutable('2026-12-22 10:00:00'));

        $events = $received->releaseEvents();
        $this->assertCount(1, $events);
        $this->assertInstanceOf(ReceivedMessageDeletedEvent::class, $events[0]);
        $this->assertSame(self::RECEIVED_ID, $events[0]->aggregateId());
    }

    private function deliver(int $unread, int $stored, ?DateTimeImmutable $now = null): ReceivedMessage
    {
        return ReceivedMessage::deliver(
            id: ReceivedMessageId::fromString(self::RECEIVED_ID),
            messageId: MessageId::fromString(self::MESSAGE_ID),
            recipientId: MemberId::fromString(self::RECIPIENT),
            unread: $unread,
            stored: $stored,
            recipientName: 'alice',
            now: $now ?? new DateTimeImmutable('2026-12-21 10:00:00'),
        );
    }

    private function reconstitute(): ReceivedMessage
    {
        $at = new DateTimeImmutable('2026-12-21 10:00:00');

        return ReceivedMessage::reconstitute(
            id: ReceivedMessageId::fromString(self::RECEIVED_ID),
            messageId: MessageId::fromString(self::MESSAGE_ID),
            recipientId: MemberId::fromString(self::RECIPIENT),
            state: ReceivedMessageState::Read,
            createdAt: $at,
            updatedAt: $at,
        );
    }
}
