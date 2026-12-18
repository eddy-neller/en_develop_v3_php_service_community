<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Api\Jukebox;

use App\Application\Jukebox\Port\CategoryRepositoryInterface;
use App\Application\Jukebox\Port\SongRepositoryInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\Jukebox\Model\Category;
use App\Domain\Jukebox\Model\Song;
use App\Domain\Jukebox\ValueObject\CategoryId;
use App\Domain\Jukebox\ValueObject\CategoryTitle;
use App\Domain\Jukebox\ValueObject\SongFile;
use App\Domain\Jukebox\ValueObject\SongId;
use App\Domain\Jukebox\ValueObject\SongOwnerId;
use App\Domain\Jukebox\ValueObject\SongTitle;
use App\Domain\SharedKernel\ValueObject\Slug;
use DateTimeImmutable;

/**
 * ```text
 * Rock (1 morceau)
 * └── Metal
 *     └── Heavy (2 morceaux)
 * Jazz
 * ```.
 *
 * Tous les morceaux ont été déposés par le même modérateur, et passent par le repository : les
 * compteurs de catégories sont donc ceux qu'une vraie série de dépôts aurait laissés.
 */
final readonly class JukeboxTestDataSeeder
{
    public const string ROCK = '1a2b3c4d-0001-4a00-8000-000000000001';

    public const string METAL = '1a2b3c4d-0002-4a00-8000-000000000002';

    public const string HEAVY = '1a2b3c4d-0003-4a00-8000-000000000003';

    public const string JAZZ = '1a2b3c4d-0004-4a00-8000-000000000004';

    public const string ROCK_SONG = '3a2b3c4d-0001-4a00-8000-000000000001';

    public const string HEAVY_SONG = '3a2b3c4d-0002-4a00-8000-000000000002';

    public const string HEAVY_SONG_FILE = '0123456789abcdef0123456789abcdef.mp3';

    public function __construct(
        private CategoryRepositoryInterface $categories,
        private SongRepositoryInterface $songs,
        private TransactionalInterface $transactional,
    ) {
    }

    public function seed(string $moderatorId): void
    {
        $this->transactional->transactional(function () use ($moderatorId): void {
            $this->categories->add($this->category(self::ROCK, 'Rock', null));
            $this->categories->add($this->category(self::METAL, 'Metal', self::ROCK));
            $this->categories->add($this->category(self::HEAVY, 'Heavy', self::METAL));
            $this->categories->add($this->category(self::JAZZ, 'Jazz', null));

            $this->songs->add($this->song(self::ROCK_SONG, self::ROCK, $moderatorId, 'Highway Star', 'fedcba9876543210fedcba9876543210.mp3', '2026-01-01'));
            $this->songs->add($this->song(self::HEAVY_SONG, self::HEAVY, $moderatorId, 'Painkiller', self::HEAVY_SONG_FILE, '2026-01-02'));
            $this->songs->add($this->song('3a2b3c4d-0003-4a00-8000-000000000003', self::HEAVY, $moderatorId, 'Breaking the Law', 'aaaabbbbccccddddeeeeffff00001111.mp3', '2026-01-03'));
        });
    }

    private function category(string $id, string $title, ?string $parentId): Category
    {
        return Category::create(
            id: CategoryId::fromString($id),
            title: CategoryTitle::fromString($title),
            slug: Slug::fromString(strtolower($title)),
            description: null,
            parentId: null === $parentId ? null : CategoryId::fromString($parentId),
            now: new DateTimeImmutable('2026-01-01 10:00:00'),
        );
    }

    private function song(string $id, string $categoryId, string $ownerId, string $title, string $fileName, string $date): Song
    {
        return Song::upload(
            id: SongId::fromString($id),
            categoryId: CategoryId::fromString($categoryId),
            ownerId: SongOwnerId::fromString($ownerId),
            title: SongTitle::fromString($title),
            file: SongFile::of($fileName, 238837, 3821446),
            now: new DateTimeImmutable($date . ' 10:00:00'),
        );
    }
}
