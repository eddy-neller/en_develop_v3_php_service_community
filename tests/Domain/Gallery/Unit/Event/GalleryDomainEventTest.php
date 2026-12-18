<?php

declare(strict_types=1);

namespace App\Tests\Domain\Gallery\Unit\Event;

use App\Domain\Gallery\Event\CategoryCreatedEvent;
use App\Domain\Gallery\Event\CategoryDeletedEvent;
use App\Domain\Gallery\Event\CategoryDomainEventInterface;
use App\Domain\Gallery\Event\CategoryMovedEvent;
use App\Domain\Gallery\Event\CategoryRevisedEvent;
use App\Domain\Gallery\ValueObject\CategoryId;
use Closure;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Le contrat commun des événements de la galerie : chacun désigne l'agrégat qui l'a émis, porte
 * l'instant du fait et garde son nom — l'outbox s'appuie dessus.
 *
 * Les événements sont construits dans le test, pas dans le fournisseur : PHPUnit ne mesure pas
 * la couverture pendant un `#[DataProvider]` (docs/coverage.md).
 */
final class GalleryDomainEventTest extends TestCase
{
    private const string CATEGORY_ID = '550e8400-e29b-41d4-a716-446655440043';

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
        yield 'created' => [static fn (CategoryId $id, DateTimeImmutable $at): CategoryDomainEventInterface => new CategoryCreatedEvent($id, $at), 'community.gallery.category.created'];
        yield 'deleted' => [static fn (CategoryId $id, DateTimeImmutable $at): CategoryDomainEventInterface => new CategoryDeletedEvent($id, $at), 'community.gallery.category.deleted'];
        yield 'moved' => [static fn (CategoryId $id, DateTimeImmutable $at): CategoryDomainEventInterface => new CategoryMovedEvent($id, null, null, $at), 'community.gallery.category.moved'];
        yield 'revised' => [static fn (CategoryId $id, DateTimeImmutable $at): CategoryDomainEventInterface => new CategoryRevisedEvent($id, $at), 'community.gallery.category.revised'];
    }

    public function testMovedEventCarriesBothParents(): void
    {
        $parentId = CategoryId::fromString(self::PARENT_ID);

        $event = new CategoryMovedEvent(CategoryId::fromString(self::CATEGORY_ID), $parentId, null, new DateTimeImmutable());

        $this->assertSame($parentId, $event->getPreviousParentId());
        $this->assertNull($event->getParentId());
    }
}
