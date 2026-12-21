<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Mailbox;

use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\Mailbox\Model\Message;
use App\Domain\Mailbox\Model\ReceivedMessage;
use App\Domain\Mailbox\ValueObject\MemberId;
use App\Domain\Mailbox\ValueObject\MessageBody;
use App\Domain\Mailbox\ValueObject\MessageId;
use App\Domain\Mailbox\ValueObject\MessageSubject;
use App\Domain\Mailbox\ValueObject\ReceivedMessageId;
use App\Domain\Mailbox\ValueObject\ReceivedMessageState;
use App\Tests\Application\Unit\Mailbox\Double\InMemoryMailboxMemberDirectory;
use App\Tests\Application\Unit\Mailbox\Double\InMemoryMessageRepository;
use App\Tests\Application\Unit\Mailbox\Double\InMemoryReceivedMessageRepository;
use App\Tests\Application\Unit\Mailbox\Double\RecordingEventBus;
use DateTimeImmutable;

/**
 * Les doubles de la messagerie, et de quoi y poser un message. `ALICE`, `BOB` et `CAROL` sont connus
 * de l'annuaire sous leur prénom en minuscules ; `DAVE` n'y est pas.
 */
trait MailboxTestTrait
{
    private InMemoryMessageRepository $messages;

    private InMemoryReceivedMessageRepository $copies;

    private InMemoryMailboxMemberDirectory $members;

    private RecordingEventBus $eventBus;

    private function setUpMailbox(): void
    {
        $this->copies = new InMemoryReceivedMessageRepository();
        $this->messages = new InMemoryMessageRepository($this->copies);
        $this->members = new InMemoryMailboxMemberDirectory();
        $this->eventBus = new RecordingEventBus();

        $this->members->know(MailboxIds::ALICE, 'alice');
        $this->members->know(MailboxIds::BOB, 'bob');
        $this->members->know(MailboxIds::CAROL, 'carol');
    }

    /**
     * @param list<string> $recipients
     */
    private function storeMessage(
        ?string $sender = MailboxIds::ALICE,
        array $recipients = [MailboxIds::BOB],
        string $id = MailboxIds::MESSAGE,
    ): Message {
        $message = Message::reconstitute(
            id: MessageId::fromString($id),
            senderId: null === $sender ? null : MemberId::fromString($sender),
            subject: MessageSubject::fromString('Saturday'),
            body: MessageBody::fromString('See you on Saturday?'),
            recipientIds: array_map(MemberId::fromString(...), $recipients),
            createdAt: new DateTimeImmutable('2026-01-01 10:00:00'),
        );
        $this->messages->add($message);

        return $message;
    }

    private function storeCopy(
        string $recipient = MailboxIds::BOB,
        ReceivedMessageState $state = ReceivedMessageState::Unread,
        string $id = MailboxIds::COPY,
        string $messageId = MailboxIds::MESSAGE,
    ): ReceivedMessage {
        $copy = ReceivedMessage::reconstitute(
            id: ReceivedMessageId::fromString($id),
            messageId: MessageId::fromString($messageId),
            recipientId: MemberId::fromString($recipient),
            state: $state,
            createdAt: new DateTimeImmutable('2026-01-01 10:00:00'),
            updatedAt: new DateTimeImmutable('2026-01-01 10:00:00'),
        );
        $this->copies->add($copy);

        return $copy;
    }

    /**
     * Remplit une boîte de `$count` copies d'un même état, de messages qui n'existent pas : seuls les
     * comptes comptent.
     */
    private function fillMailbox(string $recipient, int $count, ReceivedMessageState $state): void
    {
        for ($i = 1; $i <= $count; ++$i) {
            $this->storeCopy($recipient, $state, sprintf('990e8400-e29b-41d4-a716-%012d', $i + (ReceivedMessageState::Unread === $state ? 0 : 5000)));
        }
    }

    private function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('2026-02-01 10:00:00');
    }

    private function clock(): ClockInterface
    {
        $clock = $this->createStub(ClockInterface::class);
        $clock->method('now')->willReturn($this->now());

        return $clock;
    }

    private function transactional(): TransactionalInterface
    {
        $transactional = $this->createStub(TransactionalInterface::class);
        $transactional->method('transactional')->willReturnCallback(static fn (callable $operation): mixed => $operation());

        return $transactional;
    }
}
