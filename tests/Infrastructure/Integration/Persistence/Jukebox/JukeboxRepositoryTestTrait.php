<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Integration\Persistence\Jukebox;

use App\Domain\Jukebox\Model\Category;
use App\Domain\Jukebox\Model\Song;
use App\Domain\Jukebox\ValueObject\CategoryDescription;
use App\Domain\Jukebox\ValueObject\CategoryId;
use App\Domain\Jukebox\ValueObject\CategoryTitle;
use App\Domain\Jukebox\ValueObject\SongFile;
use App\Domain\Jukebox\ValueObject\SongId;
use App\Domain\Jukebox\ValueObject\SongOwnerId;
use App\Domain\Jukebox\ValueObject\SongTitle;
use App\Domain\SharedKernel\ValueObject\Slug;
use App\Infrastructure\Adapter\Uuid\RamseyUuidGenerator;
use App\Infrastructure\Persistence\Doctrine\Jukebox\CategoryMapper;
use App\Infrastructure\Persistence\Doctrine\Jukebox\DoctrineCategoryRepository;
use App\Infrastructure\Persistence\Doctrine\Jukebox\DoctrineSongRepository;
use App\Infrastructure\Persistence\Doctrine\Jukebox\SongMapper;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Un arbre de quatre niveaux, partagé par les deux tests :
 *
 * ```text
 * rock (ROCK)
 * └── metal (METAL)
 *     └── heavy (HEAVY)
 *         └── nwobhm (NWOBHM)
 * jazz (JAZZ)
 * ```
 */
trait JukeboxRepositoryTestTrait
{
    private const string ROCK = '11111111-1111-4111-8111-111111111111';

    private const string METAL = '22222222-2222-4222-8222-222222222222';

    private const string HEAVY = '33333333-3333-4333-8333-333333333333';

    private const string NWOBHM = '44444444-4444-4444-8444-444444444444';

    private const string JAZZ = '55555555-5555-4555-8555-555555555555';

    private const string OWNER = '66666666-6666-4666-8666-666666666666';

    private EntityManagerInterface $em;

    private DoctrineCategoryRepository $categories;

    private DoctrineSongRepository $songs;

    private function bootRepositories(): void
    {
        self::bootKernel();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $em);
        $this->em = $em;
        $this->categories = new DoctrineCategoryRepository($em, new CategoryMapper($em), new RamseyUuidGenerator());
        $this->songs = new DoctrineSongRepository($em, new SongMapper($em), new RamseyUuidGenerator());
    }

    private function seedTree(): void
    {
        $this->categories->add($this->category(self::ROCK, 'Rock', null));
        $this->categories->add($this->category(self::METAL, 'Metal', self::ROCK));
        $this->categories->add($this->category(self::HEAVY, 'Heavy', self::METAL));
        $this->categories->add($this->category(self::NWOBHM, 'Nwobhm', self::HEAVY));
        $this->categories->add($this->category(self::JAZZ, 'Jazz', null));

        $this->em->clear();
    }

    private function category(string $id, string $title, ?string $parentId, ?string $description = null): Category
    {
        return Category::create(
            id: CategoryId::fromString($id),
            title: CategoryTitle::fromString($title),
            slug: Slug::fromString(strtolower($title)),
            description: null === $description ? null : CategoryDescription::fromString($description),
            parentId: null === $parentId ? null : CategoryId::fromString($parentId),
            now: new DateTimeImmutable('2026-12-18 10:00:00'),
        );
    }

    private function song(string $categoryId, string $title = 'Get Wild', ?string $id = null): Song
    {
        return Song::upload(
            id: null === $id ? $this->songs->nextIdentity() : SongId::fromString($id),
            categoryId: CategoryId::fromString($categoryId),
            ownerId: SongOwnerId::fromString(self::OWNER),
            title: SongTitle::fromString($title),
            file: SongFile::of('abc.mp3', 245000, 4738643),
            now: new DateTimeImmutable('2026-12-18 10:00:00'),
        );
    }

    private function songCount(string $categoryId): int
    {
        return (int) $this->em->getConnection()->fetchOne('SELECT song_count FROM jukebox_category WHERE id = :id', ['id' => $categoryId]);
    }

    /**
     * L'invariant du compteur stocké : il vaut toujours le vrai nombre de morceaux de la catégorie.
     */
    private function assertSongCountsMatchTheSongs(): void
    {
        $drifts = $this->em->getConnection()->fetchAllAssociative(
            'SELECT c.id, c.song_count, COUNT(s.id) AS real_count FROM jukebox_category c'
            . ' LEFT JOIN jukebox_song s ON s.category_id = c.id GROUP BY c.id, c.song_count'
            . ' HAVING c.song_count <> COUNT(s.id)',
        );

        self::assertSame([], $drifts, 'song_count drifted from the real number of songs');
    }
}
