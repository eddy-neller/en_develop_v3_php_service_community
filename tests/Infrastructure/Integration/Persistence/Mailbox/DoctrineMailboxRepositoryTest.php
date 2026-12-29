<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Integration\Persistence\Mailbox;

use App\Domain\Mailbox\Exception\MessageNotFoundException;
use App\Domain\Mailbox\Model\Message;
use App\Domain\Mailbox\Model\ReceivedMessage;
use App\Domain\Mailbox\ValueObject\MemberId;
use App\Domain\Mailbox\ValueObject\MessageBody;
use App\Domain\Mailbox\ValueObject\MessageId;
use App\Domain\Mailbox\ValueObject\MessageSubject;
use App\Domain\Mailbox\ValueObject\ReceivedMessageId;
use App\Domain\Mailbox\ValueObject\ReceivedMessageState;
use App\Infrastructure\Adapter\Uuid\RamseyUuidGenerator;
use App\Infrastructure\Persistence\Doctrine\Mailbox\DoctrineMessageRepository;
use App\Infrastructure\Persistence\Doctrine\Mailbox\DoctrineReceivedMessageRepository;
use App\Infrastructure\Persistence\Doctrine\Mailbox\MailboxMapper;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Les deux repositories du module ensemble : une copie n'existe pas sans son message.
 *
 * DAMA garde chaque test dans une transaction : les verrous consultatifs de `lockMailboxes()` y
 * restent tenus jusqu'à la fin du test, ce qui permet de les compter.
 */
final class DoctrineMailboxRepositoryTest extends KernelTestCase
{
    private const string FIRST_MESSAGE = 'a1111111-1111-4111-8111-111111111111';

    private const string SECOND_MESSAGE = 'a2222222-2222-4222-8222-222222222222';

    private const string THIRD_MESSAGE = 'a3333333-3333-4333-8333-333333333333';

    private const string FIRST_COPY = 'b1111111-1111-4111-8111-111111111111';

    private const string SECOND_COPY = 'b2222222-2222-4222-8222-222222222222';

    private const string THIRD_COPY = 'b3333333-3333-4333-8333-333333333333';

    private const string FOURTH_COPY = 'b4444444-4444-4444-8444-444444444444';

    private const string ALICE = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';

    private const string BOB = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';

    private const string CAROL = 'cccccccc-cccc-4ccc-8ccc-cccccccccccc';

    private EntityManagerInterface $em;

    private DoctrineMessageRepository $messages;

    private DoctrineReceivedMessageRepository $received;

    protected function setUp(): void
    {
        self::bootKernel();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $em);

        $this->em = $em;
        $mapper = new MailboxMapper();
        $this->messages = new DoctrineMessageRepository($em, $mapper, new RamseyUuidGenerator());
        $this->received = new DoctrineReceivedMessageRepository($em, $mapper, new RamseyUuidGenerator());
    }

    public function testNextIdentityDrawsADifferentIdentifierEachTime(): void
    {
        $this->assertFalse($this->messages->nextIdentity()->equals($this->messages->nextIdentity()));
        $this->assertFalse($this->received->nextIdentity()->equals($this->received->nextIdentity()));
    }

    public function testAMessageAndItsCopyAreStored(): void
    {
        $this->sendTo(self::FIRST_MESSAGE, self::ALICE, [self::BOB, self::CAROL], 1);
        $this->deliver(self::FIRST_COPY, self::FIRST_MESSAGE, self::BOB, ReceivedMessageState::Read, 2);
        $this->em->clear();

        $message = $this->messages->findById(MessageId::fromString(self::FIRST_MESSAGE));
        $this->assertNotNull($message);
        $this->assertSame(self::ALICE, $message->getSenderId()?->toString());
        $this->assertSame('Subject 1', $message->getSubject()->toString());
        $this->assertSame('Body of message 1', $message->getBody()->toString());
        $this->assertSame([self::BOB, self::CAROL], array_map(static fn (MemberId $id): string => $id->toString(), $message->getRecipientIds()));
        $this->assertSame('2026-01-01 10:00:00', $message->getCreatedAt()->format('Y-m-d H:i:s'));

        $copy = $this->received->findById(ReceivedMessageId::fromString(self::FIRST_COPY));
        $this->assertNotNull($copy);
        $this->assertSame(self::FIRST_MESSAGE, $copy->getMessageId()->toString());
        $this->assertSame(self::BOB, $copy->getRecipientId()->toString());
        $this->assertSame(ReceivedMessageState::Read, $copy->getState());
        $this->assertSame('2026-01-02 10:00:00', $copy->getCreatedAt()->format('Y-m-d H:i:s'));
    }

    public function testFindByIdIsNullForAnUnknownIdentifier(): void
    {
        $this->assertNull($this->messages->findById(MessageId::fromString(self::FIRST_MESSAGE)));
        $this->assertNull($this->received->findById(ReceivedMessageId::fromString(self::FIRST_COPY)));
    }

    public function testACopyOfAnUnknownMessageIsRefused(): void
    {
        $this->expectException(MessageNotFoundException::class);

        $this->deliver(self::FIRST_COPY, self::FIRST_MESSAGE, self::BOB);
    }

    public function testFindByIdsReadsAPageOfMessagesAtOnce(): void
    {
        $this->sendTo(self::FIRST_MESSAGE, self::ALICE, [self::BOB], 1);
        $this->sendTo(self::SECOND_MESSAGE, self::BOB, [self::ALICE], 2);
        $this->em->clear();

        $found = $this->messages->findByIds([
            MessageId::fromString(self::SECOND_MESSAGE),
            MessageId::fromString(self::THIRD_MESSAGE),
            MessageId::fromString(self::FIRST_MESSAGE),
            MessageId::fromString(self::SECOND_MESSAGE),
        ]);

        $ids = array_keys($found);
        sort($ids);
        $this->assertSame([self::FIRST_MESSAGE, self::SECOND_MESSAGE], $ids);
        $this->assertSame([], $this->messages->findByIds([]));
    }

    public function testListSentByGoesFromTheNewestToTheOldest(): void
    {
        $this->sendTo(self::FIRST_MESSAGE, self::ALICE, [self::BOB], 1);
        $this->sendTo(self::SECOND_MESSAGE, self::BOB, [self::ALICE], 2);
        $this->sendTo(self::THIRD_MESSAGE, self::ALICE, [self::CAROL], 3);
        $this->em->clear();

        $page = $this->messages->listSentBy(MemberId::fromString(self::ALICE), 1, 1);

        $this->assertSame(2, $page['totalItems']);
        $this->assertSame(2, $page['totalPages']);
        $this->assertSame([self::THIRD_MESSAGE], array_map(static fn (Message $message): string => $message->getId()->toString(), $page['items']));
        $this->assertSame(1, $this->messages->listSentBy(MemberId::fromString(self::ALICE), 1, 0)['totalPages']);
    }

    public function testListInFiltersTheMailboxByState(): void
    {
        $this->sendTo(self::FIRST_MESSAGE, self::ALICE, [self::BOB, self::CAROL], 1);
        $this->sendTo(self::SECOND_MESSAGE, self::CAROL, [self::BOB], 2);
        $this->deliver(self::FIRST_COPY, self::FIRST_MESSAGE, self::BOB, ReceivedMessageState::Read, 1);
        $this->deliver(self::SECOND_COPY, self::SECOND_MESSAGE, self::BOB, ReceivedMessageState::Unread, 2);
        $this->deliver(self::THIRD_COPY, self::FIRST_MESSAGE, self::CAROL, ReceivedMessageState::Unread, 1);
        $this->sendTo(self::THIRD_MESSAGE, self::ALICE, [self::BOB], 3);
        $this->deliver(self::FOURTH_COPY, self::THIRD_MESSAGE, self::BOB, ReceivedMessageState::Archived, 3);
        $this->em->clear();

        $bob = MemberId::fromString(self::BOB);
        $all = $this->received->listIn($bob, [], 1, 10);
        $unread = $this->received->listIn($bob, [ReceivedMessageState::Unread], 1, 10);
        $inbox = $this->received->listIn($bob, [ReceivedMessageState::Unread, ReceivedMessageState::Read], 1, 10);

        $this->assertSame([self::FOURTH_COPY, self::SECOND_COPY, self::FIRST_COPY], $this->ids($all['items']));
        $this->assertSame(1, $all['totalPages']);
        $this->assertSame([self::SECOND_COPY], $this->ids($unread['items']));
        $this->assertSame([self::SECOND_COPY, self::FIRST_COPY], $this->ids($inbox['items']), 'Lus et non lus mêlés, du plus récent au plus ancien.');
        $this->assertSame(2, $inbox['totalItems']);
        $this->assertSame(1, $this->received->listIn($bob, [], 1, 0)['totalPages']);
    }

    public function testCountInCountsAMailboxWholeOrByState(): void
    {
        $this->sendTo(self::FIRST_MESSAGE, self::ALICE, [self::BOB], 1);
        $this->sendTo(self::SECOND_MESSAGE, self::CAROL, [self::BOB], 2);
        $this->deliver(self::FIRST_COPY, self::FIRST_MESSAGE, self::BOB, ReceivedMessageState::Deleted);
        $this->deliver(self::SECOND_COPY, self::SECOND_MESSAGE, self::BOB);

        $bob = MemberId::fromString(self::BOB);
        $this->assertSame(2, $this->received->countIn($bob));
        $this->assertSame(1, $this->received->countIn($bob, [ReceivedMessageState::Unread]));
        $this->assertSame(2, $this->received->countIn($bob, ReceivedMessageState::cases()));
        $this->assertSame(0, $this->received->countIn(MemberId::fromString(self::ALICE)));
    }

    public function testSaveWritesTheNewState(): void
    {
        $this->sendTo(self::FIRST_MESSAGE, self::ALICE, [self::BOB], 1);
        $this->deliver(self::FIRST_COPY, self::FIRST_MESSAGE, self::BOB);
        $this->em->clear();

        $copy = $this->received->findById(ReceivedMessageId::fromString(self::FIRST_COPY));
        $this->assertNotNull($copy);
        $copy->changeState(MemberId::fromString(self::BOB), ReceivedMessageState::Archived, new DateTimeImmutable('2026-02-01 10:00:00'));
        $this->received->save($copy);
        $this->em->clear();

        $saved = $this->received->findById(ReceivedMessageId::fromString(self::FIRST_COPY));
        $this->assertSame(ReceivedMessageState::Archived, $saved?->getState());
        $this->assertSame('2026-02-01 10:00:00', $saved->getUpdatedAt()->format('Y-m-d H:i:s'));
    }

    public function testSaveOfAnUnknownCopyIsNotFound(): void
    {
        $this->expectException(MessageNotFoundException::class);

        $this->received->save($this->copy(self::FIRST_COPY, self::FIRST_MESSAGE, self::BOB));
    }

    public function testFindForUpdateLocksTheCopies(): void
    {
        $this->sendTo(self::FIRST_MESSAGE, self::ALICE, [self::BOB, self::CAROL], 1);
        $this->deliver(self::FIRST_COPY, self::FIRST_MESSAGE, self::BOB);
        $this->deliver(self::SECOND_COPY, self::FIRST_MESSAGE, self::CAROL);
        $this->em->clear();

        $this->em->getConnection()->transactional(function (): void {
            $this->assertNotNull($this->received->findByIdForUpdate(ReceivedMessageId::fromString(self::FIRST_COPY)));
            $this->assertNull($this->received->findByIdForUpdate(ReceivedMessageId::fromString(self::THIRD_COPY)));

            $found = $this->received->findByIdsForUpdate([
                ReceivedMessageId::fromString(self::SECOND_COPY),
                ReceivedMessageId::fromString(self::FIRST_COPY),
                ReceivedMessageId::fromString(self::THIRD_COPY),
            ]);

            $this->assertSame([self::FIRST_COPY, self::SECOND_COPY], array_keys($found));
        });

        $this->assertSame([], $this->received->findByIdsForUpdate([]));
    }

    public function testFindAllInReadsAWholeMailbox(): void
    {
        $this->sendTo(self::FIRST_MESSAGE, self::ALICE, [self::BOB, self::CAROL], 1);
        $this->deliver(self::FIRST_COPY, self::FIRST_MESSAGE, self::BOB);
        $this->deliver(self::SECOND_COPY, self::FIRST_MESSAGE, self::CAROL);

        $this->assertSame([self::FIRST_COPY], $this->ids($this->received->findAllIn(MemberId::fromString(self::BOB))));
    }

    public function testDeleteRemovesTheCopyOnly(): void
    {
        $this->sendTo(self::FIRST_MESSAGE, self::ALICE, [self::BOB], 1);
        $copy = $this->deliver(self::FIRST_COPY, self::FIRST_MESSAGE, self::BOB);

        $this->received->delete($copy);
        $this->received->delete($copy);

        $this->em->clear();

        $this->assertNull($this->received->findById(ReceivedMessageId::fromString(self::FIRST_COPY)));
        $this->assertNotNull($this->messages->findById(MessageId::fromString(self::FIRST_MESSAGE)));
    }

    /**
     * Alice a envoyé deux messages : l'un est encore dans la boîte de Bob, l'autre n'a plus de copie.
     */
    public function testForgetSenderDeletesWhatNobodyReadsAndAnonymisesTheRest(): void
    {
        $this->sendTo(self::FIRST_MESSAGE, self::ALICE, [self::BOB], 1);
        $this->sendTo(self::SECOND_MESSAGE, self::ALICE, [self::CAROL], 2);
        $this->sendTo(self::THIRD_MESSAGE, self::BOB, [self::ALICE], 3);
        $this->deliver(self::FIRST_COPY, self::FIRST_MESSAGE, self::BOB);

        $this->messages->forgetSender(MemberId::fromString(self::ALICE));

        $kept = $this->messages->findById(MessageId::fromString(self::FIRST_MESSAGE));
        $this->assertNotNull($kept);
        $this->assertNull($kept->getSenderId());
        $this->assertNull($this->messages->findById(MessageId::fromString(self::SECOND_MESSAGE)));
        $this->assertSame(self::BOB, $this->messages->findById(MessageId::fromString(self::THIRD_MESSAGE))?->getSenderId()?->toString());
    }

    public function testDeleteIfOrphanOnlyDeletesAMessageWithoutSenderNorCopy(): void
    {
        $this->sendTo(self::FIRST_MESSAGE, self::ALICE, [self::BOB], 1);
        $this->sendTo(self::SECOND_MESSAGE, self::ALICE, [self::BOB], 2);
        $this->deliver(self::FIRST_COPY, self::FIRST_MESSAGE, self::BOB);
        $this->messages->forgetSender(MemberId::fromString(self::ALICE));
        $this->sendTo(self::THIRD_MESSAGE, self::BOB, [self::CAROL], 3);

        $this->messages->deleteIfOrphan(MessageId::fromString(self::FIRST_MESSAGE));
        $this->messages->deleteIfOrphan(MessageId::fromString(self::THIRD_MESSAGE));
        $this->assertNotNull($this->messages->findById(MessageId::fromString(self::FIRST_MESSAGE)), 'Bob lit encore sa copie.');
        $this->assertNotNull($this->messages->findById(MessageId::fromString(self::THIRD_MESSAGE)), 'Bob retrouve encore ce message dans ses envois.');

        $copy = $this->received->findById(ReceivedMessageId::fromString(self::FIRST_COPY));
        $this->assertNotNull($copy);
        $this->received->delete($copy);
        $this->messages->deleteIfOrphan(MessageId::fromString(self::FIRST_MESSAGE));
        $this->em->clear();

        $this->assertNull($this->messages->findById(MessageId::fromString(self::FIRST_MESSAGE)));
    }

    public function testLockMailboxesHoldsOneLockPerMemberUntilTheEndOfTheTransaction(): void
    {
        $this->received->lockMailboxes([MemberId::fromString(self::CAROL), MemberId::fromString(self::ALICE), MemberId::fromString(self::CAROL)]);
        $this->received->lockMailboxes([MemberId::fromString(self::BOB)]);

        $this->assertSame(3, (int) $this->em->getConnection()->fetchOne(
            "SELECT COUNT(*) FROM pg_locks WHERE locktype = 'advisory' AND pid = pg_backend_pid()",
        ));
    }

    /**
     * @param list<string> $recipients
     */
    private function sendTo(string $id, string $sender, array $recipients, int $day): void
    {
        $this->messages->add(Message::reconstitute(
            id: MessageId::fromString($id),
            senderId: MemberId::fromString($sender),
            subject: MessageSubject::fromString('Subject ' . $day),
            body: MessageBody::fromString('Body of message ' . $day),
            recipientIds: array_map(MemberId::fromString(...), $recipients),
            createdAt: new DateTimeImmutable(sprintf('2026-01-%02d 10:00:00', $day)),
        ));
    }

    private function deliver(string $id, string $messageId, string $recipient, ReceivedMessageState $state = ReceivedMessageState::Unread, int $day = 1): ReceivedMessage
    {
        $copy = $this->copy($id, $messageId, $recipient, $state, $day);
        $this->received->add($copy);

        return $copy;
    }

    private function copy(string $id, string $messageId, string $recipient, ReceivedMessageState $state = ReceivedMessageState::Unread, int $day = 1): ReceivedMessage
    {
        $at = new DateTimeImmutable(sprintf('2026-01-%02d 10:00:00', $day));

        return ReceivedMessage::reconstitute(
            id: ReceivedMessageId::fromString($id),
            messageId: MessageId::fromString($messageId),
            recipientId: MemberId::fromString($recipient),
            state: $state,
            createdAt: $at,
            updatedAt: $at,
        );
    }

    /**
     * @param list<ReceivedMessage> $copies
     *
     * @return list<string>
     */
    private function ids(array $copies): array
    {
        return array_map(static fn (ReceivedMessage $copy): string => $copy->getId()->toString(), $copies);
    }
}
