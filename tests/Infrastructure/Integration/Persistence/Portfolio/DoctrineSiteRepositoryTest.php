<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Integration\Persistence\Portfolio;

use App\Domain\Portfolio\Exception\SiteNotFoundException;
use App\Domain\Portfolio\Exception\SiteTitleAlreadyUsedException;
use App\Domain\Portfolio\Model\Site;
use App\Domain\Portfolio\ValueObject\SiteDate;
use App\Domain\Portfolio\ValueObject\SiteDescription;
use App\Domain\Portfolio\ValueObject\SiteId;
use App\Domain\Portfolio\ValueObject\SiteRole;
use App\Domain\Portfolio\ValueObject\SiteTechnology;
use App\Domain\Portfolio\ValueObject\SiteTitle;
use App\Domain\Portfolio\ValueObject\SiteUrl;
use App\Domain\SharedKernel\ValueObject\Slug;
use App\Infrastructure\Persistence\Doctrine\Portfolio\DoctrineSiteRepository;
use App\Infrastructure\Persistence\Doctrine\Portfolio\SiteEntity;
use App\Infrastructure\Persistence\Doctrine\Portfolio\SiteMapper;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DoctrineSiteRepositoryTest extends KernelTestCase
{
    private const string FIRST_ID = '11111111-1111-4111-8111-111111111111';

    private const string SECOND_ID = '22222222-2222-4222-8222-222222222222';

    private const string THIRD_ID = '33333333-3333-4333-8333-333333333333';

    private EntityManagerInterface $em;

    private DoctrineSiteRepository $repository;

    protected function setUp(): void
    {
        self::bootKernel();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $em);
        $this->em = $em;

        $repository = self::getContainer()->get(DoctrineSiteRepository::class);
        self::assertInstanceOf(DoctrineSiteRepository::class, $repository);
        $this->repository = $repository;
    }

    public function testAddedSiteIsReadBackWithItsTranslationsAndDay(): void
    {
        $this->repository->add($this->site(self::FIRST_ID, imageName: 'abc.png'));
        $this->em->clear();

        $site = $this->repository->findById(SiteId::fromString(self::FIRST_ID));

        $this->assertNotNull($site);
        $this->assertSame('Site 11111111', $site->getTitle()->toString());
        $this->assertSame('2011-03-31', $site->getDate()->toString());
        $this->assertSame(['en' => 'Developer', 'fr' => 'Développeur'], $site->getRole()->toArray());
        $this->assertSame(['en' => 'A contest.'], $site->getDescription()->toArray());
        $this->assertSame(42, $site->getClickCount());
        $this->assertTrue($site->isPublished());
        $this->assertSame('abc.png', $site->getImageName());
    }

    public function testFindByIdReturnsNullForAnUnknownSite(): void
    {
        $this->assertNull($this->repository->findById(SiteId::fromString(self::FIRST_ID)));
    }

    /**
     * `save()` ne réécrit jamais le compteur : un clic compté entre la lecture de l'agrégat et son
     * enregistrement n'est pas perdu.
     */
    public function testSavePersistsARevisionWithoutOverwritingClicks(): void
    {
        $this->repository->add($this->site(self::FIRST_ID));
        $this->em->clear();

        $site = $this->repository->findById(SiteId::fromString(self::FIRST_ID));
        $this->assertNotNull($site);
        $this->assertTrue($this->repository->incrementClickCount(SiteId::fromString(self::FIRST_ID)));

        $site->revise(
            title: null,
            slug: null,
            url: null,
            date: SiteDate::fromString('2012-01-15'),
            role: null,
            technology: SiteTechnology::fromString('Symfony'),
            description: null,
            now: new DateTimeImmutable('2025-02-01 10:00:00'),
        );
        $site->unpublish(new DateTimeImmutable('2025-02-01 10:00:00'));

        $this->repository->save($site);
        $this->em->clear();

        $reloaded = $this->repository->findById(SiteId::fromString(self::FIRST_ID));
        $this->assertNotNull($reloaded);
        $this->assertSame('2012-01-15', $reloaded->getDate()->toString());
        $this->assertSame('Symfony', $reloaded->getTechnology()->toString());
        $this->assertFalse($reloaded->isPublished());
        $this->assertSame(43, $reloaded->getClickCount());
        $this->assertSame('2025-02-01 10:00:00', $reloaded->getUpdatedAt()->format('Y-m-d H:i:s'));
    }

    public function testSaveThrowsForASiteThatIsNotStored(): void
    {
        $this->expectException(SiteNotFoundException::class);

        $this->repository->save($this->site(self::FIRST_ID));
    }

    public function testDeleteRemovesTheSite(): void
    {
        $this->repository->add($this->site(self::FIRST_ID));

        $this->repository->delete($this->site(self::FIRST_ID));

        $this->em->clear();

        $this->assertNull($this->repository->findById(SiteId::fromString(self::FIRST_ID)));
    }

    public function testIncrementClickCountOnlyCountsPublishedSites(): void
    {
        $this->repository->add($this->site(self::FIRST_ID));
        $this->repository->add($this->site(self::SECOND_ID, published: false));

        $this->assertTrue($this->repository->incrementClickCount(SiteId::fromString(self::FIRST_ID)));
        $this->assertFalse($this->repository->incrementClickCount(SiteId::fromString(self::SECOND_ID)));
        $this->assertFalse($this->repository->incrementClickCount(SiteId::fromString(self::THIRD_ID)));
        $this->em->clear();

        $this->assertSame(43, $this->repository->findById(SiteId::fromString(self::FIRST_ID))?->getClickCount());
        $this->assertSame(42, $this->repository->findById(SiteId::fromString(self::SECOND_ID))?->getClickCount());
    }

    public function testIsTitleOrSlugTakenChecksBothAndIgnoresTheSiteItself(): void
    {
        $this->repository->add($this->site(self::FIRST_ID));

        $this->assertTrue($this->repository->isTitleOrSlugTaken(SiteTitle::fromString('Site 11111111'), Slug::fromString('other')));
        $this->assertTrue($this->repository->isTitleOrSlugTaken(SiteTitle::fromString('Other'), Slug::fromString('site-11111111')));
        $this->assertFalse($this->repository->isTitleOrSlugTaken(SiteTitle::fromString('Other'), Slug::fromString('other')));
        $this->assertFalse($this->repository->isTitleOrSlugTaken(
            SiteTitle::fromString('Site 11111111'),
            Slug::fromString('site-11111111'),
            SiteId::fromString(self::FIRST_ID),
        ));
    }

    /**
     * Deux créations qui ont passé ensemble le contrôle du cas d'usage : la contrainte unique
     * répond le même 409 que lui.
     */
    public function testTheUniqueConstraintBecomesADomainConflict(): void
    {
        $this->repository->add($this->site(self::FIRST_ID));

        $this->expectException(SiteTitleAlreadyUsedException::class);

        $this->repository->add($this->site(self::SECOND_ID, title: 'Site 11111111'));
    }

    public function testListFiltersOnPublicationAndPaginatesWithATotalOrder(): void
    {
        foreach ([self::THIRD_ID, self::FIRST_ID, self::SECOND_ID] as $id) {
            $this->repository->add($this->site($id));
        }
        $this->repository->add($this->site('44444444-4444-4444-8444-444444444444', published: false));

        $firstPage = $this->repository->list(true, null, ['date' => 'DESC'], 1, 2);
        $secondPage = $this->repository->list(true, null, ['date' => 'DESC'], 2, 2);

        $this->assertSame(3, $firstPage['totalItems']);
        $this->assertSame(2, $firstPage['totalPages']);
        $this->assertSame([self::FIRST_ID, self::SECOND_ID], $this->ids($firstPage['items']));
        $this->assertSame([self::THIRD_ID], $this->ids($secondPage['items']));
        $this->assertSame(4, $this->repository->list(null, null, [], 1, 10)['totalItems']);
        $this->assertSame(1, $this->repository->list(false, null, [], 1, 10)['totalItems']);
    }

    /**
     * @param list<string> $ids
     */
    #[DataProvider('provideSearches')]
    public function testListSearchesEveryTextOfTheSite(?bool $published, string $search, array $ids): void
    {
        $this->repository->add($this->site(self::FIRST_ID, title: 'Théâtre 100% créole'));
        $this->repository->add($this->site(self::SECOND_ID, published: false, title: 'Theatre_club'));
        $this->repository->add($this->site(
            self::THIRD_ID,
            title: 'Jardin',
            url: 'https://www.guadeloupe.gp',
            role: ['en' => 'Lead', 'fr' => 'Chargé de projet'],
            technology: 'Symfony',
            description: ['en' => 'An island.', 'fr' => 'Une île.'],
        ));

        $this->em->clear();

        $found = $this->repository->list($published, $search, [], 1, 10);

        $this->assertSame($ids, $this->ids($found['items']));
        $this->assertSame(count($ids), $found['totalItems']);
    }

    /**
     * @return iterable<string, array{bool|null, string, list<string>}>
     */
    public static function provideSearches(): iterable
    {
        yield 'without the accents' => [null, 'THEATRE', [self::FIRST_ID, self::SECOND_ID]];
        yield 'with an accent the title may lack' => [null, 'théÂtre', [self::FIRST_ID, self::SECOND_ID]];
        yield 'among the published sites' => [true, 'theatre', [self::FIRST_ID]];
        yield 'a percent sign is a character' => [null, '0% c', [self::FIRST_ID]];
        yield 'so is an underscore' => [null, '_', [self::SECOND_ID]];
        yield 'in the description, without the accents' => [null, 'une ile', [self::THIRD_ID]];
        yield 'in the role' => [null, 'charge de', [self::THIRD_ID]];
        yield 'in the technology' => [null, 'SYMFONY', [self::THIRD_ID]];
        yield 'in the url' => [null, 'guadeloupe', [self::THIRD_ID]];
        yield 'nothing' => [null, 'jazz', []];
    }

    public function testListOrdersByClicksAndTitle(): void
    {
        $this->repository->add($this->site(self::FIRST_ID, title: 'Bravo'));
        $this->repository->add($this->site(self::SECOND_ID, title: 'Alpha'));
        $this->repository->incrementClickCount(SiteId::fromString(self::FIRST_ID));

        $this->assertSame([self::FIRST_ID, self::SECOND_ID], $this->ids($this->repository->list(null, null, ['nbClic' => 'DESC'], 1, 10)['items']));
        $this->assertSame([self::SECOND_ID, self::FIRST_ID], $this->ids($this->repository->list(null, null, ['title' => 'ASC'], 1, 10)['items']));
    }

    /**
     * Un aller-retour de mapping sans changement métier ne doit rien rendre sale : ni la date
     * (objet recréé), ni les traductions JSON (`src/Infrastructure/AGENTS.md`, « Champs immuables »).
     */
    public function testMappingRoundTripLeavesAnEmptyChangeset(): void
    {
        $this->repository->add($this->site(self::FIRST_ID));
        $this->em->clear();

        $entity = $this->em->find(SiteEntity::class, self::FIRST_ID);
        $this->assertInstanceOf(SiteEntity::class, $entity);

        $mapper = new SiteMapper();
        $mapper->toDoctrine($mapper->toDomain($entity), $entity);

        $unitOfWork = $this->em->getUnitOfWork();
        $unitOfWork->computeChangeSets();

        $this->assertSame([], $unitOfWork->getEntityChangeSet($entity));
    }

    /**
     * @param list<Site> $sites
     *
     * @return list<string>
     */
    private function ids(array $sites): array
    {
        return array_map(static fn (Site $site): string => $site->getId()->toString(), $sites);
    }

    /**
     * @param array<string, string> $role
     * @param array<string, string> $description
     */
    private function site(
        string $id,
        bool $published = true,
        ?string $title = null,
        ?string $imageName = null,
        string $url = 'https://www.concours-outremer.org',
        array $role = ['en' => 'Developer', 'fr' => 'Développeur'],
        string $technology = 'PHP, SQL',
        array $description = ['en' => 'A contest.'],
    ): Site {
        $title ??= 'Site ' . substr($id, 0, 8);
        $createdAt = new DateTimeImmutable('2025-01-01 10:00:00');

        return Site::reconstitute(
            id: SiteId::fromString($id),
            title: SiteTitle::fromString($title),
            slug: Slug::fromString(strtolower(trim((string) preg_replace('/[^a-z0-9]+/i', '-', $title), '-'))),
            url: SiteUrl::fromString($url),
            date: SiteDate::fromString('2011-03-31'),
            role: SiteRole::fromTranslations($role),
            technology: SiteTechnology::fromString($technology),
            description: SiteDescription::fromTranslations($description),
            published: $published,
            clickCount: 42,
            imageName: $imageName,
            createdAt: $createdAt,
            updatedAt: $createdAt,
        );
    }
}
