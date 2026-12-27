<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Integration\Persistence\Contact;

use App\Domain\Contact\Exception\ContactAlreadyExistsException;
use App\Domain\Contact\Exception\ContactNotFoundException;
use App\Domain\Contact\Model\Contact;
use App\Domain\Contact\ValueObject\ContactId;
use App\Domain\Contact\ValueObject\ContactStatus;
use App\Domain\Contact\ValueObject\MemberId;
use App\Infrastructure\Adapter\Uuid\RamseyUuidGenerator;
use App\Infrastructure\Persistence\Doctrine\Contact\ContactMapper;
use App\Infrastructure\Persistence\Doctrine\Contact\DoctrineContactRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Result;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * DAMA garde chaque test dans une transaction : les verrous consultatifs de `lockMembers()` y restent
 * tenus jusqu'à la fin du test, ce qui permet de les compter.
 */
final class DoctrineContactRepositoryTest extends KernelTestCase
{
    private const string FIRST_ID = 'c1111111-1111-4111-8111-111111111111';

    private const string SECOND_ID = 'c2222222-2222-4222-8222-222222222222';

    private const string THIRD_ID = 'c3333333-3333-4333-8333-333333333333';

    private const string FOURTH_ID = 'c4444444-4444-4444-8444-444444444444';

    private const string ALICE = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';

    private const string BOB = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';

    private const string CAROL = 'cccccccc-cccc-4ccc-8ccc-cccccccccccc';

    private const string DAVE = 'dddddddd-dddd-4ddd-8ddd-dddddddddddd';

    private const string ERIN = 'eeeeeeee-eeee-4eee-8eee-eeeeeeeeeeee';

    private EntityManagerInterface $em;

    private DoctrineContactRepository $repository;

    protected function setUp(): void
    {
        self::bootKernel();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $em);

        $this->em = $em;
        $this->repository = new DoctrineContactRepository($em, new ContactMapper(), new RamseyUuidGenerator());
    }

    public function testNextIdentityDrawsADifferentIdentifierEachTime(): void
    {
        $this->assertFalse($this->repository->nextIdentity()->equals($this->repository->nextIdentity()));
    }

    public function testAddStoresTheRequest(): void
    {
        $this->repository->add($this->contact(self::FIRST_ID, self::ALICE, self::BOB, ContactStatus::Accepted));
        $this->em->clear();

        $contact = $this->repository->findById(ContactId::fromString(self::FIRST_ID));

        $this->assertNotNull($contact);
        $this->assertSame(self::ALICE, $contact->getRequesterId()->toString());
        $this->assertSame(self::BOB, $contact->getRecipientId()->toString());
        $this->assertSame(ContactStatus::Accepted, $contact->getStatus());
        $this->assertSame('2026-01-01 10:00:00', $contact->getCreatedAt()->format('Y-m-d H:i:s'));
    }

    public function testAddRefusesASecondRequestBetweenTheSameMembersWhicheverWayItGoes(): void
    {
        $this->repository->add($this->contact(self::FIRST_ID, self::ALICE, self::BOB));

        $this->expectException(ContactAlreadyExistsException::class);
        $this->expectExceptionMessage('A request between you and this member already exists.');

        $this->repository->add($this->contact(self::SECOND_ID, self::BOB, self::ALICE));
    }

    public function testFindByIdReturnsNullForAnUnknownRequest(): void
    {
        $this->assertNull($this->repository->findById(ContactId::fromString(self::FIRST_ID)));
    }

    public function testFindByIdForUpdateReadsTheRequestOrNull(): void
    {
        $this->repository->add($this->contact(self::FIRST_ID, self::ALICE, self::BOB));
        $this->em->clear();

        $contact = $this->em->getConnection()->transactional(fn (): ?Contact => $this->repository->findByIdForUpdate(ContactId::fromString(self::FIRST_ID)));

        $this->assertSame(self::BOB, $contact?->getRecipientId()->toString());
        $this->assertNull($this->em->getConnection()->transactional(fn (): ?Contact => $this->repository->findByIdForUpdate(ContactId::fromString(self::SECOND_ID))));
    }

    public function testFindBetweenFindsTheRequestInBothDirections(): void
    {
        $this->repository->add($this->contact(self::FIRST_ID, self::ALICE, self::BOB));
        $this->repository->add($this->contact(self::SECOND_ID, self::CAROL, self::ALICE));

        $this->em->clear();

        $this->assertSame(self::FIRST_ID, $this->repository->findBetween($this->member(self::ALICE), $this->member(self::BOB))?->getId()->toString());
        $this->assertSame(self::FIRST_ID, $this->repository->findBetween($this->member(self::BOB), $this->member(self::ALICE))?->getId()->toString());
        $this->assertNull($this->repository->findBetween($this->member(self::BOB), $this->member(self::CAROL)));
    }

    public function testCountUnacceptedSentByCountsThePendingAndIgnoredRequestsTheMemberSent(): void
    {
        $this->repository->add($this->contact(self::FIRST_ID, self::ALICE, self::BOB));
        $this->repository->add($this->contact(self::SECOND_ID, self::ALICE, self::CAROL, ContactStatus::Ignored));
        $this->repository->add($this->contact(self::THIRD_ID, self::ALICE, self::DAVE, ContactStatus::Accepted));
        $this->repository->add($this->contact(self::FOURTH_ID, self::ERIN, self::ALICE));

        $this->assertSame(2, $this->repository->countUnacceptedSentBy($this->member(self::ALICE)));
        $this->assertSame(0, $this->repository->countUnacceptedSentBy($this->member(self::BOB)));
    }

    public function testCountAcceptedOfCountsOnlyTheContactsOnBothSides(): void
    {
        $this->repository->add($this->contact(self::FIRST_ID, self::ALICE, self::BOB, ContactStatus::Accepted));
        $this->repository->add($this->contact(self::SECOND_ID, self::CAROL, self::ALICE, ContactStatus::Accepted));
        $this->repository->add($this->contact(self::THIRD_ID, self::DAVE, self::ALICE));
        $this->repository->add($this->contact(self::FOURTH_ID, self::ALICE, self::ERIN, ContactStatus::Ignored));

        $this->assertSame(2, $this->repository->countAcceptedOf($this->member(self::ALICE)));
        $this->assertSame(0, $this->repository->countAcceptedOf($this->member(self::DAVE)));
    }

    public function testCountPendingReceivedByCountsOnlyTheRequestsStillAwaitingAnAnswer(): void
    {
        $this->repository->add($this->contact(self::FIRST_ID, self::BOB, self::ALICE));
        $this->repository->add($this->contact(self::SECOND_ID, self::CAROL, self::ALICE, ContactStatus::Ignored));
        $this->repository->add($this->contact(self::THIRD_ID, self::DAVE, self::ALICE, ContactStatus::Accepted));
        $this->repository->add($this->contact(self::FOURTH_ID, self::ALICE, 'eeeeeeee-eeee-4eee-8eee-eeeeeeeeeeee'));

        $this->assertSame(1, $this->repository->countPendingReceivedBy($this->member(self::ALICE)));
    }

    public function testListAcceptedOfListsTheContactsOnBothSidesNewestFirst(): void
    {
        $this->repository->add($this->contact(self::FIRST_ID, self::ALICE, self::BOB, ContactStatus::Accepted, day: 1));
        $this->repository->add($this->contact(self::SECOND_ID, self::CAROL, self::ALICE, ContactStatus::Accepted, day: 3));
        $this->repository->add($this->contact(self::THIRD_ID, self::DAVE, self::ALICE, day: 2));
        $this->repository->add($this->contact(self::FOURTH_ID, self::BOB, self::CAROL, ContactStatus::Accepted, day: 4));

        $result = $this->repository->listAcceptedOf($this->member(self::ALICE), 1, 30);

        $this->assertSame([self::SECOND_ID, self::FIRST_ID], $this->ids($result['items']));
        $this->assertSame(2, $result['totalItems']);
        $this->assertSame(1, $result['totalPages']);
    }

    public function testListAcceptedOfListsTheLastAcceptedFirstWhateverTheRequestDate(): void
    {
        $this->repository->add($this->contact(self::FIRST_ID, self::ALICE, self::BOB, ContactStatus::Accepted, day: 1, answeredDay: 9));
        $this->repository->add($this->contact(self::SECOND_ID, self::CAROL, self::ALICE, ContactStatus::Accepted, day: 5, answeredDay: 6));

        $result = $this->repository->listAcceptedOf($this->member(self::ALICE), 1, 30);

        $this->assertSame([self::FIRST_ID, self::SECOND_ID], $this->ids($result['items']));
    }

    public function testListAcceptedOfIsPaginated(): void
    {
        $this->repository->add($this->contact(self::FIRST_ID, self::ALICE, self::BOB, ContactStatus::Accepted, day: 1));
        $this->repository->add($this->contact(self::SECOND_ID, self::CAROL, self::ALICE, ContactStatus::Accepted, day: 2));
        $this->repository->add($this->contact(self::THIRD_ID, self::DAVE, self::ALICE, ContactStatus::Accepted, day: 3));

        $result = $this->repository->listAcceptedOf($this->member(self::ALICE), 2, 2);

        $this->assertSame([self::FIRST_ID], $this->ids($result['items']));
        $this->assertSame(3, $result['totalItems']);
        $this->assertSame(2, $result['totalPages']);
    }

    public function testListReceivedByListsTheRequestsTheMemberReceived(): void
    {
        $this->repository->add($this->contact(self::FIRST_ID, self::BOB, self::ALICE, day: 1));
        $this->repository->add($this->contact(self::SECOND_ID, self::CAROL, self::ALICE, ContactStatus::Ignored, day: 2));
        $this->repository->add($this->contact(self::THIRD_ID, self::ALICE, self::DAVE, day: 3));

        $all = $this->repository->listReceivedBy($this->member(self::ALICE), [], 1, 30);
        $ignored = $this->repository->listReceivedBy($this->member(self::ALICE), [ContactStatus::Ignored], 1, 30);

        $this->assertSame([self::SECOND_ID, self::FIRST_ID], $this->ids($all['items']));
        $this->assertSame([self::SECOND_ID], $this->ids($ignored['items']));
        $this->assertSame(1, $ignored['totalItems']);
    }

    public function testListSentByListsTheRequestsTheMemberSent(): void
    {
        $this->repository->add($this->contact(self::FIRST_ID, self::ALICE, self::BOB, day: 1));
        $this->repository->add($this->contact(self::SECOND_ID, self::ALICE, self::CAROL, ContactStatus::Accepted, day: 2));
        $this->repository->add($this->contact(self::THIRD_ID, self::DAVE, self::ALICE, day: 3));
        $this->repository->add($this->contact(self::FOURTH_ID, self::ALICE, self::ERIN, ContactStatus::Ignored, day: 4));

        $all = $this->repository->listSentBy($this->member(self::ALICE), [], 1, 30);
        $pending = $this->repository->listSentBy($this->member(self::ALICE), [ContactStatus::Asked], 1, 30);
        $open = $this->repository->listSentBy($this->member(self::ALICE), [ContactStatus::Asked, ContactStatus::Ignored], 1, 30);

        $this->assertSame([self::FOURTH_ID, self::SECOND_ID, self::FIRST_ID], $this->ids($all['items']));
        $this->assertSame([self::FIRST_ID], $this->ids($pending['items']));
        $this->assertSame([self::FOURTH_ID, self::FIRST_ID], $this->ids($open['items']));
        $this->assertSame(2, $open['totalItems']);
    }

    /**
     * Triés par date de réponse, ses envois diraient à l'auteur lesquels ont été ignorés.
     */
    public function testListSentByFollowsTheSendingDateNotTheAnswer(): void
    {
        $this->repository->add($this->contact(self::FIRST_ID, self::ALICE, self::BOB, ContactStatus::Ignored, day: 1, answeredDay: 9));
        $this->repository->add($this->contact(self::SECOND_ID, self::ALICE, self::CAROL, day: 2));

        $sent = $this->repository->listSentBy($this->member(self::ALICE), [], 1, 30);

        $this->assertSame([self::SECOND_ID, self::FIRST_ID], $this->ids($sent['items']));
    }

    public function testFindInvolvingFindsEveryRequestOfTheMember(): void
    {
        $this->repository->add($this->contact(self::FIRST_ID, self::ALICE, self::BOB));
        $this->repository->add($this->contact(self::SECOND_ID, self::CAROL, self::ALICE, ContactStatus::Ignored));
        $this->repository->add($this->contact(self::THIRD_ID, self::BOB, self::CAROL, ContactStatus::Accepted));

        $this->assertSame([self::FIRST_ID, self::SECOND_ID], $this->ids($this->repository->findInvolving($this->member(self::ALICE))));
    }

    public function testSavePersistsTheAnswer(): void
    {
        $this->repository->add($this->contact(self::FIRST_ID, self::ALICE, self::BOB));
        $this->em->clear();
        $contact = $this->repository->findById(ContactId::fromString(self::FIRST_ID));
        $this->assertNotNull($contact);

        $contact->answer($this->member(self::BOB), ContactStatus::Accepted, 0, 0, new DateTimeImmutable('2026-02-01 10:00:00'));
        $this->repository->save($contact);
        $this->em->clear();

        $reloaded = $this->repository->findById(ContactId::fromString(self::FIRST_ID));
        $this->assertNotNull($reloaded);
        $this->assertSame(ContactStatus::Accepted, $reloaded->getStatus());
        $this->assertSame('2026-02-01 10:00:00', $reloaded->getUpdatedAt()->format('Y-m-d H:i:s'));
        $this->assertSame('2026-01-01 10:00:00', $reloaded->getCreatedAt()->format('Y-m-d H:i:s'));
    }

    public function testSaveThrowsForARequestThatIsNotStored(): void
    {
        $this->expectException(ContactNotFoundException::class);

        $this->repository->save($this->contact(self::FIRST_ID, self::ALICE, self::BOB));
    }

    public function testDeleteRemovesTheRequestAndIgnoresOneAlreadyGone(): void
    {
        $contact = $this->contact(self::FIRST_ID, self::ALICE, self::BOB);
        $this->repository->add($contact);

        $this->repository->delete($contact);
        $this->repository->delete($contact);

        $this->em->clear();

        $this->assertNull($this->repository->findById(ContactId::fromString(self::FIRST_ID)));
    }

    public function testLockMembersHoldsOneLockPerMemberUntilTheEndOfTheTransaction(): void
    {
        $this->repository->lockMembers($this->member(self::BOB), $this->member(self::ALICE));
        $this->repository->lockMembers($this->member(self::CAROL), $this->member(self::CAROL));

        $this->assertSame(3, (int) $this->em->getConnection()->fetchOne(
            "SELECT COUNT(*) FROM pg_locks WHERE locktype = 'advisory' AND pid = pg_backend_pid()",
        ));
    }

    /**
     * Deux demandes croisées prennent leurs verrous dans le même ordre : sinon chacune tiendrait celui
     * que l'autre attend.
     */
    public function testLockMembersFollowsTheSameOrderWhicheverWayTheRequestGoes(): void
    {
        $locks = [];
        $connection = $this->createStub(Connection::class);
        $connection->method('executeQuery')->willReturnCallback(function (string $sql, array $params) use (&$locks): Result {
            $locks[] = $params['lock'];

            return $this->createStub(Result::class);
        });
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('getConnection')->willReturn($connection);
        $repository = new DoctrineContactRepository($em, new ContactMapper(), new RamseyUuidGenerator());

        $repository->lockMembers($this->member(self::ALICE), $this->member(self::BOB));
        $repository->lockMembers($this->member(self::BOB), $this->member(self::ALICE));

        $inOrder = ['community-contact-' . self::ALICE, 'community-contact-' . self::BOB];
        $this->assertSame([...$inOrder, ...$inOrder], $locks);
    }

    /**
     * `RowShareLock` est ce qu'un `SELECT … FOR UPDATE` prend sur la table, et qu'aucune autre
     * requête de ce test ne prend.
     */
    public function testFindByIdForUpdateLocksTheRow(): void
    {
        $this->repository->add($this->contact(self::FIRST_ID, self::ALICE, self::BOB));
        $this->em->clear();
        $rowLocks = fn (): int => (int) $this->em->getConnection()->fetchOne(
            "SELECT COUNT(*) FROM pg_locks WHERE relation = 'contact'::regclass AND mode = 'RowShareLock' AND pid = pg_backend_pid()",
        );

        $this->repository->findById(ContactId::fromString(self::FIRST_ID));
        $this->assertSame(0, $rowLocks());

        $this->em->clear();
        $this->em->getConnection()->transactional(fn (): ?Contact => $this->repository->findByIdForUpdate(ContactId::fromString(self::FIRST_ID)));
        $this->assertSame(1, $rowLocks());
    }

    private function contact(string $id, string $requester, string $recipient, ContactStatus $status = ContactStatus::Asked, int $day = 1, ?int $answeredDay = null): Contact
    {
        $createdAt = new DateTimeImmutable(sprintf('2026-01-%02d 10:00:00', $day));

        return Contact::reconstitute(
            id: ContactId::fromString($id),
            requesterId: $this->member($requester),
            recipientId: $this->member($recipient),
            status: $status,
            createdAt: $createdAt,
            updatedAt: null === $answeredDay ? $createdAt : new DateTimeImmutable(sprintf('2026-01-%02d 10:00:00', $answeredDay)),
        );
    }

    private function member(string $id): MemberId
    {
        return MemberId::fromString($id);
    }

    /**
     * @param list<Contact> $contacts
     *
     * @return list<string>
     */
    private function ids(array $contacts): array
    {
        return array_map(static fn (Contact $contact): string => $contact->getId()->toString(), $contacts);
    }
}
