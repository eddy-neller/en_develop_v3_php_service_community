<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Integration\Persistence\Member;

use App\Domain\Member\Model\Member;
use App\Domain\Member\ValueObject\MemberProfile;
use App\Domain\Member\ValueObject\MemberStatus;
use App\Domain\Member\ValueObject\MemberUsername;
use App\Domain\Member\ValueObject\UserAccountId;
use App\Infrastructure\Persistence\Doctrine\Member\DoctrineMemberRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DoctrineMemberRepositoryTest extends KernelTestCase
{
    private const string ACCOUNT = '11111111-1111-4111-8111-111111111111';

    private const string OTHER = '22222222-2222-4222-8222-222222222222';

    private const string DELETED = '33333333-3333-4333-8333-333333333333';

    private EntityManagerInterface $em;

    private DoctrineMemberRepository $repository;

    protected function setUp(): void
    {
        self::bootKernel();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $em);
        $this->em = $em;

        $repository = self::getContainer()->get(DoctrineMemberRepository::class);
        self::assertInstanceOf(DoctrineMemberRepository::class, $repository);
        $this->repository = $repository;
    }

    public function testAddedMemberIsReadBackWithItsUsernameAndDates(): void
    {
        $asOf = new DateTimeImmutable('2026-12-01 09:00:00');
        $now = new DateTimeImmutable('2026-12-01 09:00:05');
        $this->repository->add(Member::provision($this->account(), MemberUsername::fromString('venom'), $asOf, $now));
        $this->em->clear();

        $member = $this->repository->findByUserAccountId($this->account());

        $this->assertNotNull($member);
        $this->assertSame('venom', $member->getUsername()?->toString());
        $this->assertEquals($asOf, $member->getUsernameAsOf());
        $this->assertSame(MemberStatus::Active, $member->getStatus());
        $this->assertEquals($now, $member->getCreatedAt());
        $this->assertEquals($now, $member->getUpdatedAt());
    }

    /**
     * La colonne n'a pas de fuseau et PHP tourne en `Europe/Paris` : sans la conversion du mapper,
     * l'instant revenait decale d'une heure, et un renommage plus ancien passait pour plus recent.
     */
    public function testUsernameAsOfSurvivesTheRoundTripAsTheSameInstant(): void
    {
        $asOf = new DateTimeImmutable('2026-12-15T11:00:00+00:00');
        $this->repository->add(Member::provision($this->account(), MemberUsername::fromString('venom'), $asOf, new DateTimeImmutable('2026-12-15 12:00:00')));
        $this->em->clear();

        $member = $this->repository->findByUserAccountId($this->account());

        $this->assertNotNull($member);
        $this->assertSame($asOf->getTimestamp(), $member->getUsernameAsOf()?->getTimestamp());
    }

    public function testFindReturnsNullForAnUnknownAccount(): void
    {
        $this->assertNull($this->repository->findByUserAccountId($this->account()));
    }

    public function testSavePersistsTheProfileAndTheUserbar(): void
    {
        $this->repository->add(Member::provision($this->account(), MemberUsername::fromString('venom'), new DateTimeImmutable('2026-12-01 09:00:00'), new DateTimeImmutable('2026-12-01 09:00:00')));
        $this->em->clear();

        $member = $this->repository->findByUserAccountId($this->account());
        $this->assertNotNull($member);
        $member->updateProfile(MemberProfile::fromArray(['city' => 'Paris', 'signature' => 'Bonjour à tous']), new DateTimeImmutable('2026-12-02 09:00:00'));
        $member->replaceUserbar('aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa.gif', new DateTimeImmutable('2026-12-02 09:00:00'));

        $this->repository->save($member);
        $this->em->clear();

        $reloaded = $this->repository->findByUserAccountId($this->account());
        $this->assertNotNull($reloaded);
        $this->assertSame(['city' => 'Paris', 'hobbies' => null, 'job' => null, 'quote' => null, 'signature' => 'Bonjour à tous', 'website' => null], $reloaded->getProfile()->toArray());
        $this->assertSame('aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa.gif', $reloaded->getUserbarName());
    }

    public function testSavePersistsADeletion(): void
    {
        $this->repository->add(Member::provision($this->account(), MemberUsername::fromString('venom'), new DateTimeImmutable('2026-12-01 09:00:00'), new DateTimeImmutable('2026-12-01 09:00:00')));
        $this->em->clear();

        $member = $this->repository->findByUserAccountId($this->account());
        $this->assertNotNull($member);
        $member->delete(new DateTimeImmutable('2026-12-02 09:00:00'));
        $this->repository->save($member);
        $this->em->clear();

        $reloaded = $this->repository->findByUserAccountId($this->account());
        $this->assertNotNull($reloaded);
        $this->assertTrue($reloaded->isDeleted());
        $this->assertNull($reloaded->getUsername());
        $this->assertEquals(new DateTimeImmutable('2026-12-02 09:00:00'), $reloaded->getUpdatedAt());
    }

    /**
     * La cle primaire departage deux provisionnements concurrents : le second echoue, et Messenger
     * le rejoue jusqu'a trouver le membre cree par le premier.
     */
    public function testASecondMemberForTheSameAccountIsRefused(): void
    {
        $this->repository->add(Member::tombstone($this->account(), new DateTimeImmutable('2026-12-01 09:00:00')));
        $this->em->clear();

        $this->expectException(UniqueConstraintViolationException::class);

        $this->repository->add(Member::tombstone($this->account(), new DateTimeImmutable('2026-12-01 09:00:00')));
    }

    public function testListMatchesTheSearchCaseInsensitively(): void
    {
        $at = new DateTimeImmutable('2026-12-01 09:00:00');
        $this->repository->add(Member::provision(UserAccountId::fromString(self::ACCOUNT), MemberUsername::fromString('ZzListVenom'), $at, $at));
        $this->repository->add(Member::provision(UserAccountId::fromString(self::OTHER), MemberUsername::fromString('zzlistanna'), $at, $at));

        $this->em->clear();

        $result = $this->repository->list('ZZLIST', ['username' => 'ASC'], 1, 10);

        $this->assertEqualsCanonicalizing(['zzlistanna', 'ZzListVenom'], array_map(static fn (Member $member): ?string => $member->getUsername()?->toString(), $result['items']));
        $this->assertSame(2, $result['totalItems']);
        $this->assertSame(1, $result['totalPages']);
    }

    /**
     * @param list<string|null> $usernames
     */
    #[DataProvider('provideProfileSearches')]
    public function testListSearchesTheCityAndTheJob(string $search, array $usernames): void
    {
        $at = new DateTimeImmutable('2026-12-01 09:00:00');
        $venom = Member::provision(UserAccountId::fromString(self::ACCOUNT), MemberUsername::fromString('venom'), $at, $at);
        $venom->updateProfile(MemberProfile::fromArray(['city' => 'Zzorléans', 'job' => 'Zzébéniste', 'hobbies' => 'Zzjardin']), $at);

        $this->repository->add($venom);
        $this->repository->add(Member::provision(UserAccountId::fromString(self::OTHER), MemberUsername::fromString('zzanna'), $at, $at));

        $this->em->clear();

        $result = $this->repository->list($search, [], 1, 10);

        $this->assertSame($usernames, array_map(static fn (Member $member): ?string => $member->getUsername()?->toString(), $result['items']));
        $this->assertSame(count($usernames), $result['totalItems']);
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function provideProfileSearches(): iterable
    {
        yield 'the city, without the accents' => ['ZZORLEANS', ['venom']];
        yield 'the job, without the accents' => ['zzebeniste', ['venom']];
        yield 'the username, with an accent it lacks' => ['zzànna', ['zzanna']];
        yield 'not the rest of the profile' => ['zzjardin', []];
    }

    public function testListLeavesTombstonesOut(): void
    {
        $at = new DateTimeImmutable('2026-12-01 09:00:00');
        $this->repository->add(Member::provision(UserAccountId::fromString(self::ACCOUNT), MemberUsername::fromString('zzlistvenom'), $at, $at));
        $this->repository->add(Member::tombstone(UserAccountId::fromString(self::DELETED), $at));

        $this->em->clear();

        $ids = array_map(static fn (Member $member): string => $member->getUserAccountId()->toString(), $this->repository->list(null, [], 1, 100)['items']);

        $this->assertContains(self::ACCOUNT, $ids);
        $this->assertNotContains(self::DELETED, $ids);
    }

    public function testListPaginatesAndSortsDescending(): void
    {
        $at = new DateTimeImmutable('2026-12-01 09:00:00');
        $this->repository->add(Member::provision(UserAccountId::fromString(self::ACCOUNT), MemberUsername::fromString('zzlistvenom'), $at, $at));
        $this->repository->add(Member::provision(UserAccountId::fromString(self::OTHER), MemberUsername::fromString('zzlistanna'), $at, $at));

        $this->em->clear();

        $result = $this->repository->list('zzlist', ['username' => 'DESC', 'unknown' => 'ASC'], 2, 1);

        $this->assertSame(['zzlistanna'], array_map(static fn (Member $member): ?string => $member->getUsername()?->toString(), $result['items']));
        $this->assertSame(2, $result['totalItems']);
        $this->assertSame(2, $result['totalPages']);
    }

    public function testListLeavesTheExcludedMemberOutOfTheItemsAndTheTotal(): void
    {
        $at = new DateTimeImmutable('2026-12-01 09:00:00');
        $this->repository->add(Member::provision(UserAccountId::fromString(self::ACCOUNT), MemberUsername::fromString('zzlistvenom'), $at, $at));
        $this->repository->add(Member::provision(UserAccountId::fromString(self::OTHER), MemberUsername::fromString('zzlistanna'), $at, $at));

        $this->em->clear();

        $result = $this->repository->list('zzlist', [], 1, 10, UserAccountId::fromString(self::ACCOUNT));

        $this->assertSame(['zzlistanna'], array_map(static fn (Member $member): ?string => $member->getUsername()?->toString(), $result['items']));
        $this->assertSame(1, $result['totalItems']);
    }

    /**
     * `%` et `_` sont cherchés tels quels : sans échappement, `_` répondrait pour n'importe quel
     * caractère, et `%` pour tous les membres.
     */
    public function testListSearchesWildcardsLiterally(): void
    {
        $at = new DateTimeImmutable('2026-12-01 09:00:00');
        $this->repository->add(Member::provision(UserAccountId::fromString(self::ACCOUNT), MemberUsername::fromString('zz_list'), $at, $at));
        $this->repository->add(Member::provision(UserAccountId::fromString(self::OTHER), MemberUsername::fromString('zzalist'), $at, $at));

        $this->em->clear();

        $result = $this->repository->list('zz_', [], 1, 10);

        $this->assertSame(['zz_list'], array_map(static fn (Member $member): ?string => $member->getUsername()?->toString(), $result['items']));
        $this->assertSame([], $this->repository->list('zz%list', [], 1, 10)['items']);
    }

    public function testSavingAMemberThatWasNeverAddedIsABug(): void
    {
        $this->expectException(LogicException::class);

        $this->repository->save(Member::tombstone($this->account(), new DateTimeImmutable('2026-12-01 09:00:00')));
    }

    private function account(): UserAccountId
    {
        return UserAccountId::fromString(self::ACCOUNT);
    }
}
