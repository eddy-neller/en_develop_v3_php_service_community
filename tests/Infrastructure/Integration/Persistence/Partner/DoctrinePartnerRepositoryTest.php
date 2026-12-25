<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Integration\Persistence\Partner;

use App\Domain\Partner\Exception\PartnerNotFoundException;
use App\Domain\Partner\Exception\PartnerTitleAlreadyUsedException;
use App\Domain\Partner\Model\Partner;
use App\Domain\Partner\ValueObject\PartnerDescription;
use App\Domain\Partner\ValueObject\PartnerId;
use App\Domain\Partner\ValueObject\PartnerOwnerId;
use App\Domain\Partner\ValueObject\PartnerTitle;
use App\Domain\Partner\ValueObject\PartnerUrl;
use App\Domain\SharedKernel\ValueObject\Slug;
use App\Infrastructure\Adapter\Uuid\RamseyUuidGenerator;
use App\Infrastructure\Persistence\Doctrine\Partner\DoctrinePartnerRepository;
use App\Infrastructure\Persistence\Doctrine\Partner\PartnerEntity;
use App\Infrastructure\Persistence\Doctrine\Partner\PartnerMapper;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DoctrinePartnerRepositoryTest extends KernelTestCase
{
    private const string FIRST_ID = '11111111-1111-4111-8111-111111111111';

    private const string SECOND_ID = '22222222-2222-4222-8222-222222222222';

    private const string THIRD_ID = '33333333-3333-4333-8333-333333333333';

    private const string ALICE = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';

    private const string BOB = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';

    private EntityManagerInterface $em;

    private DoctrinePartnerRepository $repository;

    protected function setUp(): void
    {
        self::bootKernel();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $em);

        $this->em = $em;
        $this->repository = new DoctrinePartnerRepository($em, new PartnerMapper(), new RamseyUuidGenerator());
    }

    public function testNextIdentityDrawsADifferentIdentifierEachTime(): void
    {
        $this->assertFalse($this->repository->nextIdentity()->equals($this->repository->nextIdentity()));
    }

    public function testAddedPartnerIsReadBackWithItsOwnerAndTranslations(): void
    {
        $this->repository->add($this->partner(self::FIRST_ID, owner: self::ALICE, imageName: 'abc.png'));
        $this->em->clear();

        $partner = $this->repository->findById(PartnerId::fromString(self::FIRST_ID));

        $this->assertNotNull($partner);
        $this->assertSame(self::ALICE, $partner->getOwnerId()?->toString());
        $this->assertSame('Partner 11111111', $partner->getTitle()->toString());
        $this->assertSame(['en' => 'A coffee shop.', 'fr' => 'Un café.'], $partner->getDescription()->toArray());
        $this->assertSame(42, $partner->getClickCount());
        $this->assertTrue($partner->isPublished());
        $this->assertSame('abc.png', $partner->getImageName());
    }

    public function testFindByIdReturnsNullForAnUnknownPartner(): void
    {
        $this->assertNull($this->repository->findById(PartnerId::fromString(self::FIRST_ID)));
    }

    /**
     * `save()` ne réécrit jamais le compteur : un clic compté entre la lecture de l'agrégat et son
     * enregistrement n'est pas perdu.
     */
    public function testSavePersistsARevisionWithoutOverwritingClicks(): void
    {
        $this->repository->add($this->partner(self::FIRST_ID));
        $this->em->clear();
        $partner = $this->repository->findById(PartnerId::fromString(self::FIRST_ID));
        $this->assertNotNull($partner);
        $this->assertTrue($this->repository->incrementClickCount(PartnerId::fromString(self::FIRST_ID)));

        $now = new DateTimeImmutable('2026-02-01 10:00:00');
        $partner->revise(null, null, PartnerUrl::fromString('https://www.cafe-noir.fr'), null, $now);
        $partner->unpublish($now);

        $this->repository->save($partner);
        $this->em->clear();

        $reloaded = $this->repository->findById(PartnerId::fromString(self::FIRST_ID));
        $this->assertNotNull($reloaded);
        $this->assertSame('https://www.cafe-noir.fr', $reloaded->getUrl()->toString());
        $this->assertFalse($reloaded->isPublished());
        $this->assertSame(43, $reloaded->getClickCount());
        $this->assertSame('2026-02-01 10:00:00', $reloaded->getUpdatedAt()->format('Y-m-d H:i:s'));
    }

    public function testSavePersistsAForgottenOwner(): void
    {
        $this->repository->add($this->partner(self::FIRST_ID, owner: self::ALICE));
        $this->em->clear();
        $partner = $this->repository->findById(PartnerId::fromString(self::FIRST_ID));
        $this->assertNotNull($partner);

        $partner->forgetOwner(new DateTimeImmutable('2026-02-01 10:00:00'));
        $this->repository->save($partner);
        $this->em->clear();

        $reloaded = $this->repository->findById(PartnerId::fromString(self::FIRST_ID));
        $this->assertNotNull($reloaded);
        $this->assertNull($reloaded->getOwnerId());
    }

    public function testSaveThrowsForAPartnerThatIsNotStored(): void
    {
        $this->expectException(PartnerNotFoundException::class);

        $this->repository->save($this->partner(self::FIRST_ID));
    }

    public function testDeleteRemovesThePartner(): void
    {
        $this->repository->add($this->partner(self::FIRST_ID));

        $this->repository->delete($this->partner(self::FIRST_ID));

        $this->em->clear();

        $this->assertNull($this->repository->findById(PartnerId::fromString(self::FIRST_ID)));
    }

    public function testIncrementClickCountOnlyCountsPublishedPartners(): void
    {
        $this->repository->add($this->partner(self::FIRST_ID));
        $this->repository->add($this->partner(self::SECOND_ID, published: false));

        $this->assertTrue($this->repository->incrementClickCount(PartnerId::fromString(self::FIRST_ID)));
        $this->assertFalse($this->repository->incrementClickCount(PartnerId::fromString(self::SECOND_ID)));
        $this->assertFalse($this->repository->incrementClickCount(PartnerId::fromString(self::THIRD_ID)));
        $this->em->clear();

        $this->assertSame(43, $this->repository->findById(PartnerId::fromString(self::FIRST_ID))?->getClickCount());
        $this->assertSame(42, $this->repository->findById(PartnerId::fromString(self::SECOND_ID))?->getClickCount());
    }

    public function testIsTitleOrSlugTakenChecksBothAndIgnoresThePartnerItself(): void
    {
        $this->repository->add($this->partner(self::FIRST_ID));

        $this->assertTrue($this->repository->isTitleOrSlugTaken(PartnerTitle::fromString('Partner 11111111'), Slug::fromString('other')));
        $this->assertTrue($this->repository->isTitleOrSlugTaken(PartnerTitle::fromString('Other'), Slug::fromString('partner-11111111')));
        $this->assertFalse($this->repository->isTitleOrSlugTaken(PartnerTitle::fromString('Other'), Slug::fromString('other')));
        $this->assertFalse($this->repository->isTitleOrSlugTaken(
            PartnerTitle::fromString('Partner 11111111'),
            Slug::fromString('partner-11111111'),
            PartnerId::fromString(self::FIRST_ID),
        ));
    }

    /**
     * Deux propositions qui ont passé ensemble le contrôle du cas d'usage : la contrainte unique
     * répond le même 409 que lui.
     */
    public function testTheUniqueConstraintBecomesADomainConflict(): void
    {
        $this->repository->add($this->partner(self::FIRST_ID));

        $this->expectException(PartnerTitleAlreadyUsedException::class);

        $this->repository->add($this->partner(self::SECOND_ID, title: 'Partner 11111111'));
    }

    public function testFindByOwnerReturnsOnlyHisPartnersPublishedOrNot(): void
    {
        $this->repository->add($this->partner(self::FIRST_ID, owner: self::ALICE));
        $this->repository->add($this->partner(self::SECOND_ID, owner: self::ALICE, published: false));
        $this->repository->add($this->partner(self::THIRD_ID, owner: self::BOB));
        $this->repository->add($this->partner('44444444-4444-4444-8444-444444444444'));

        $this->assertSame([self::FIRST_ID, self::SECOND_ID], $this->ids($this->repository->findByOwner(PartnerOwnerId::fromString(self::ALICE))));
    }

    public static function provideReaders(): iterable
    {
        $published = 'Published by Alice';
        $orphan = 'Pending without owner';
        $pendingAlice = 'Pending by Alice';
        $pendingBob = 'Pending by Bob';

        yield 'anonymous' => [null, false, null, [$published]];
        yield 'anonymous asking for pending ones' => [null, false, false, []];
        yield 'Alice' => [self::ALICE, false, null, [$pendingAlice, $published]];
        yield 'Alice asking for pending ones' => [self::ALICE, false, false, [$pendingAlice]];
        yield 'Bob' => [self::BOB, false, null, [$pendingBob, $published]];
        yield 'administrator' => [self::BOB, true, null, [$pendingAlice, $pendingBob, $orphan, $published]];
        yield 'administrator asking for pending ones' => [self::BOB, true, false, [$pendingAlice, $pendingBob, $orphan]];
        yield 'administrator asking for published ones' => [self::BOB, true, true, [$published]];
    }

    /**
     * La même règle que `Partner::isVisibleTo()`, traduite en requête : total et pages compris.
     *
     * @param list<string> $expectedTitles
     */
    #[DataProvider('provideReaders')]
    public function testListShowsEachReaderWhatHeMaySee(?string $viewer, bool $canSeeUnpublished, ?bool $published, array $expectedTitles): void
    {
        $this->repository->add($this->partner(self::FIRST_ID, owner: self::ALICE, title: 'Published by Alice'));
        $this->repository->add($this->partner(self::SECOND_ID, owner: self::ALICE, published: false, title: 'Pending by Alice'));
        $this->repository->add($this->partner(self::THIRD_ID, owner: self::BOB, published: false, title: 'Pending by Bob'));
        $this->repository->add($this->partner('44444444-4444-4444-8444-444444444444', published: false, title: 'Pending without owner'));

        $result = $this->repository->list(
            viewer: null !== $viewer ? PartnerOwnerId::fromString($viewer) : null,
            canSeeUnpublished: $canSeeUnpublished,
            published: $published,
            search: null,
            orderBy: ['title' => 'ASC'],
            page: 1,
            itemsPerPage: 10,
        );

        $this->assertSame($expectedTitles, array_map(static fn (Partner $partner): string => $partner->getTitle()->toString(), $result['items']));
        $this->assertSame(count($expectedTitles), $result['totalItems']);
    }

    /**
     * @param list<string> $expectedIds
     */
    #[DataProvider('provideSearches')]
    public function testListSearchesTheTitleTheDescriptionAndTheUrl(string $search, array $expectedIds): void
    {
        $this->repository->add($this->partner(self::FIRST_ID, title: 'Café 100% Crème', slug: 'cafe-creme'));
        $this->repository->add($this->partner(self::SECOND_ID, title: 'Boulangerie', url: 'https://www.fournil.fr', description: ['en' => 'Bread.', 'fr' => 'Du pain doré.']));
        $this->repository->add($this->partner(self::THIRD_ID, owner: self::ALICE, published: false, title: 'Cafe Alice'));

        $result = $this->repository->list(null, false, null, $search, ['title' => 'ASC'], 1, 10);

        $this->assertSame($expectedIds, $this->ids($result['items']));
        $this->assertSame(count($expectedIds), $result['totalItems']);
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function provideSearches(): iterable
    {
        yield 'without the accents, published only' => ['CAFE', [self::FIRST_ID]];
        yield 'with an accent the title lacks' => ['boulangérie', [self::SECOND_ID]];
        yield 'a percent sign is a character' => ['0% c', [self::FIRST_ID]];
        yield 'in the description, without the accents' => ['pain dore', [self::SECOND_ID]];
        yield 'in the url' => ['FOURNIL', [self::SECOND_ID]];
        yield 'nothing found' => ['b%e', []];
    }

    /**
     * Le propriétaire n'est montré qu'à l'administrateur : personne d'autre ne le trouve.
     */
    public function testOnlyAnAdministratorSearchesTheOwner(): void
    {
        $this->em->getConnection()->insert('member', [
            'user_account_id' => self::ALICE,
            'username' => 'Zoé',
            'status' => 'active',
            'profile' => '{}',
            'created_at' => '2026-01-01 10:00:00',
            'updated_at' => '2026-01-01 10:00:00',
        ]);
        $this->repository->add($this->partner(self::FIRST_ID, owner: self::ALICE));
        $this->repository->add($this->partner(self::SECOND_ID));

        $this->assertSame([self::FIRST_ID], $this->ids($this->repository->list(null, true, null, 'ZOE', [], 1, 10)['items']));
        $this->assertSame([], $this->repository->list(PartnerOwnerId::fromString(self::ALICE), false, null, 'ZOE', [], 1, 10)['items']);
    }

    public function testListPaginatesWithATotalOrder(): void
    {
        foreach ([self::THIRD_ID, self::FIRST_ID, self::SECOND_ID] as $id) {
            $this->repository->add($this->partner($id));
        }

        $firstPage = $this->repository->list(null, false, null, null, ['nbClic' => 'DESC'], 1, 2);
        $secondPage = $this->repository->list(null, false, null, null, ['nbClic' => 'DESC'], 2, 2);

        $this->assertSame(3, $firstPage['totalItems']);
        $this->assertSame(2, $firstPage['totalPages']);
        $this->assertSame([self::FIRST_ID, self::SECOND_ID], $this->ids($firstPage['items']));
        $this->assertSame([self::THIRD_ID], $this->ids($secondPage['items']));
    }

    public function testListOrdersByClicks(): void
    {
        $this->repository->add($this->partner(self::FIRST_ID));
        $this->repository->add($this->partner(self::SECOND_ID));
        $this->repository->incrementClickCount(PartnerId::fromString(self::SECOND_ID));

        $this->assertSame([self::SECOND_ID, self::FIRST_ID], $this->ids($this->repository->list(null, false, null, null, ['nbClic' => 'DESC'], 1, 10)['items']));
    }

    /**
     * Un aller-retour de mapping sans changement métier ne doit rien rendre sale : ni le
     * propriétaire (objet recréé), ni les traductions JSON (`src/Infrastructure/AGENTS.md`,
     * « Champs immuables »).
     */
    public function testMappingRoundTripLeavesAnEmptyChangeset(): void
    {
        $this->repository->add($this->partner(self::FIRST_ID, owner: self::ALICE));
        $this->em->clear();
        $entity = $this->em->find(PartnerEntity::class, self::FIRST_ID);
        $this->assertInstanceOf(PartnerEntity::class, $entity);

        $mapper = new PartnerMapper();
        $mapper->toDoctrine($mapper->toDomain($entity), $entity);

        $unitOfWork = $this->em->getUnitOfWork();
        $unitOfWork->computeChangeSets();

        $this->assertSame([], $unitOfWork->getEntityChangeSet($entity));
    }

    /**
     * @param list<Partner> $partners
     *
     * @return list<string>
     */
    private function ids(array $partners): array
    {
        return array_map(static fn (Partner $partner): string => $partner->getId()->toString(), $partners);
    }

    /**
     * @param array<string, string> $description
     */
    private function partner(
        string $id,
        ?string $owner = null,
        bool $published = true,
        ?string $title = null,
        ?string $imageName = null,
        ?string $slug = null,
        string $url = 'https://www.cafe-creme.fr',
        array $description = ['en' => 'A coffee shop.', 'fr' => 'Un café.'],
    ): Partner {
        $title ??= 'Partner ' . substr($id, 0, 8);
        $createdAt = new DateTimeImmutable('2026-01-01 10:00:00');

        return Partner::reconstitute(
            id: PartnerId::fromString($id),
            ownerId: null !== $owner ? PartnerOwnerId::fromString($owner) : null,
            title: PartnerTitle::fromString($title),
            slug: Slug::fromString($slug ?? strtolower(str_replace(' ', '-', $title))),
            url: PartnerUrl::fromString($url),
            description: PartnerDescription::fromTranslations($description),
            published: $published,
            clickCount: 42,
            imageName: $imageName,
            createdAt: $createdAt,
            updatedAt: $createdAt,
        );
    }
}
