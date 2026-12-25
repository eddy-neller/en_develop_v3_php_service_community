<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Jukebox;

use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\SlugGeneratorInterface;
use App\Application\Shared\Port\TransactionalInterface;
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
use App\Tests\Application\Unit\Jukebox\Double\InMemoryCategoryRepository;
use App\Tests\Application\Unit\Jukebox\Double\InMemorySongRepository;
use App\Tests\Application\Unit\Jukebox\Double\RecordingEventBus;
use DateTimeImmutable;

/**
 * Un arbre de quatre catégories et ses doubles :
 *
 * ```text
 * Rock (ROCK, 1 morceau)
 * └── Metal (METAL, 2 morceaux)
 *     └── Heavy (HEAVY, 4 morceaux)
 * Jazz (JAZZ, 0 morceau)
 * ```
 */
trait JukeboxTestTrait
{
    private InMemoryCategoryRepository $categories;

    private InMemorySongRepository $songs;

    private RecordingEventBus $eventBus;

    private function setUpJukebox(): void
    {
        $this->categories = new InMemoryCategoryRepository();
        $this->songs = new InMemorySongRepository();
        $this->eventBus = new RecordingEventBus();

        $this->categories->add($this->category(JukeboxIds::ROCK, 'Rock', null, 1));
        $this->categories->add($this->category(JukeboxIds::METAL, 'Metal', JukeboxIds::ROCK, 2));
        $this->categories->add($this->category(JukeboxIds::HEAVY, 'Heavy', JukeboxIds::METAL, 4));
        $this->categories->add($this->category(JukeboxIds::JAZZ, 'Jazz', null, 0));
    }

    private function category(string $id, string $title, ?string $parentId, int $songCount, ?string $description = null): Category
    {
        return Category::reconstitute(
            id: CategoryId::fromString($id),
            title: CategoryTitle::fromString($title),
            slug: Slug::fromString(strtolower($title)),
            description: null === $description ? null : CategoryDescription::fromString($description),
            parentId: null === $parentId ? null : CategoryId::fromString($parentId),
            songCount: $songCount,
            createdAt: new DateTimeImmutable('2026-01-01 10:00:00'),
            updatedAt: new DateTimeImmutable('2026-01-01 10:00:00'),
        );
    }

    private function storeSong(?string $ownerId = JukeboxIds::MODERATOR, string $categoryId = JukeboxIds::HEAVY): Song
    {
        $song = Song::reconstitute(
            id: SongId::fromString(JukeboxIds::SONG),
            categoryId: CategoryId::fromString($categoryId),
            ownerId: null === $ownerId ? null : SongOwnerId::fromString($ownerId),
            title: SongTitle::fromString('Get Wild'),
            file: SongFile::of('old.mp3', 238837, 1934944),
            listenCount: 7,
            createdAt: new DateTimeImmutable('2026-01-01 10:00:00'),
            updatedAt: new DateTimeImmutable('2026-01-01 10:00:00'),
        );
        $this->songs->add($song);

        return $song;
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

    private function slugGenerator(): SlugGeneratorInterface
    {
        $slugGenerator = $this->createStub(SlugGeneratorInterface::class);
        $slugGenerator->method('generate')->willReturnCallback(
            static fn (string $value): Slug => Slug::fromString(trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($value)), '-')),
        );

        return $slugGenerator;
    }
}
