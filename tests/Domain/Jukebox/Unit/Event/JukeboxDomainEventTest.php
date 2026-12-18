<?php

declare(strict_types=1);

namespace App\Tests\Domain\Jukebox\Unit\Event;

use App\Domain\Jukebox\Event\CategoryCreatedEvent;
use App\Domain\Jukebox\Event\CategoryDeletedEvent;
use App\Domain\Jukebox\Event\CategoryDomainEventInterface;
use App\Domain\Jukebox\Event\CategoryMovedEvent;
use App\Domain\Jukebox\Event\CategoryRevisedEvent;
use App\Domain\Jukebox\Event\SongDeletedEvent;
use App\Domain\Jukebox\Event\SongDomainEventInterface;
use App\Domain\Jukebox\Event\SongFileReplacedEvent;
use App\Domain\Jukebox\Event\SongListenedEvent;
use App\Domain\Jukebox\Event\SongMovedEvent;
use App\Domain\Jukebox\Event\SongOwnerForgottenEvent;
use App\Domain\Jukebox\Event\SongRenamedEvent;
use App\Domain\Jukebox\Event\SongUploadedEvent;
use App\Domain\Jukebox\ValueObject\CategoryId;
use App\Domain\Jukebox\ValueObject\SongId;
use Closure;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Le contrat commun des événements du jukebox : chacun désigne l'agrégat qui l'a émis, porte
 * l'instant du fait et garde son nom — l'outbox s'appuie dessus.
 *
 * Les événements sont construits dans le test, pas dans le fournisseur : PHPUnit ne mesure pas
 * la couverture pendant un `#[DataProvider]` (docs/coverage.md).
 */
final class JukeboxDomainEventTest extends TestCase
{
    private const string CATEGORY_ID = '550e8400-e29b-41d4-a716-446655440043';

    private const string SONG_ID = '550e8400-e29b-41d4-a716-446655440045';

    private const string PARENT_ID = '550e8400-e29b-41d4-a716-446655440044';

    /**
     * @param Closure(CategoryId, DateTimeImmutable): CategoryDomainEventInterface $factory
     */
    #[DataProvider('categoryEvents')]
    public function testCategoryEventDescribesTheFactOfItsCategory(Closure $factory, string $expectedName): void
    {
        $categoryId = CategoryId::fromString(self::CATEGORY_ID);
        $occurredOn = new DateTimeImmutable('2026-12-18 10:00:00');

        $event = $factory($categoryId, $occurredOn);

        $this->assertSame($categoryId, $event->getCategoryId());
        $this->assertSame(self::CATEGORY_ID, $event->aggregateId());
        $this->assertSame($occurredOn, $event->occurredOn());
        $this->assertSame($expectedName, $event->eventName());
        $this->assertNotSame('', $event->eventId());
    }

    /**
     * @return iterable<string, array{Closure(CategoryId, DateTimeImmutable): CategoryDomainEventInterface, string}>
     */
    public static function categoryEvents(): iterable
    {
        yield 'created' => [static fn (CategoryId $id, DateTimeImmutable $at): CategoryDomainEventInterface => new CategoryCreatedEvent($id, $at), 'community.jukebox.category.created'];
        yield 'deleted' => [static fn (CategoryId $id, DateTimeImmutable $at): CategoryDomainEventInterface => new CategoryDeletedEvent($id, $at), 'community.jukebox.category.deleted'];
        yield 'moved' => [static fn (CategoryId $id, DateTimeImmutable $at): CategoryDomainEventInterface => new CategoryMovedEvent($id, null, null, $at), 'community.jukebox.category.moved'];
        yield 'revised' => [static fn (CategoryId $id, DateTimeImmutable $at): CategoryDomainEventInterface => new CategoryRevisedEvent($id, $at), 'community.jukebox.category.revised'];
    }

    public function testMovedEventCarriesBothParents(): void
    {
        $parentId = CategoryId::fromString(self::PARENT_ID);

        $event = new CategoryMovedEvent(CategoryId::fromString(self::CATEGORY_ID), $parentId, null, new DateTimeImmutable());

        $this->assertSame($parentId, $event->getPreviousParentId());
        $this->assertNull($event->getParentId());
    }

    /**
     * @param Closure(SongId, DateTimeImmutable): SongDomainEventInterface $factory
     */
    #[DataProvider('songEvents')]
    public function testSongEventDescribesTheFactOfItsSong(Closure $factory, string $expectedName): void
    {
        $songId = SongId::fromString(self::SONG_ID);
        $occurredOn = new DateTimeImmutable('2026-12-18 10:00:00');

        $event = $factory($songId, $occurredOn);

        $this->assertSame($songId, $event->getSongId());
        $this->assertSame(self::SONG_ID, $event->aggregateId());
        $this->assertSame($occurredOn, $event->occurredOn());
        $this->assertSame($expectedName, $event->eventName());
        $this->assertNotSame('', $event->eventId());
    }

    /**
     * @return iterable<string, array{Closure(SongId, DateTimeImmutable): SongDomainEventInterface, string}>
     */
    public static function songEvents(): iterable
    {
        yield 'deleted' => [static fn (SongId $id, DateTimeImmutable $at): SongDomainEventInterface => new SongDeletedEvent($id, $at), 'community.jukebox.song.deleted'];
        yield 'file replaced' => [static fn (SongId $id, DateTimeImmutable $at): SongDomainEventInterface => new SongFileReplacedEvent($id, $at), 'community.jukebox.song.file_replaced'];
        yield 'listened' => [static fn (SongId $id, DateTimeImmutable $at): SongDomainEventInterface => new SongListenedEvent($id, $at), 'community.jukebox.song.listened'];
        yield 'moved' => [static fn (SongId $id, DateTimeImmutable $at): SongDomainEventInterface => new SongMovedEvent($id, CategoryId::fromString(self::CATEGORY_ID), CategoryId::fromString(self::PARENT_ID), $at), 'community.jukebox.song.moved'];
        yield 'owner forgotten' => [static fn (SongId $id, DateTimeImmutable $at): SongDomainEventInterface => new SongOwnerForgottenEvent($id, $at), 'community.jukebox.song.owner_forgotten'];
        yield 'renamed' => [static fn (SongId $id, DateTimeImmutable $at): SongDomainEventInterface => new SongRenamedEvent($id, $at), 'community.jukebox.song.renamed'];
        yield 'uploaded' => [static fn (SongId $id, DateTimeImmutable $at): SongDomainEventInterface => new SongUploadedEvent($id, $at), 'community.jukebox.song.uploaded'];
    }

    public function testSongMovedEventCarriesBothCategories(): void
    {
        $event = new SongMovedEvent(SongId::fromString(self::SONG_ID), CategoryId::fromString(self::CATEGORY_ID), CategoryId::fromString(self::PARENT_ID), new DateTimeImmutable());

        $this->assertSame(self::CATEGORY_ID, $event->getPreviousCategoryId()->toString());
        $this->assertSame(self::PARENT_ID, $event->getCategoryId()->toString());
    }
}
