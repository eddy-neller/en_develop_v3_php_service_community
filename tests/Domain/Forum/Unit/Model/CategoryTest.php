<?php

declare(strict_types=1);

namespace App\Tests\Domain\Forum\Unit\Model;

use App\Domain\Forum\Event\CategoryCreatedEvent;
use App\Domain\Forum\Event\CategoryDeletedEvent;
use App\Domain\Forum\Event\CategoryMovedEvent;
use App\Domain\Forum\Event\CategoryRepositionedEvent;
use App\Domain\Forum\Event\CategoryRevisedEvent;
use App\Domain\Forum\Exception\CategoryDepthException;
use App\Domain\Forum\Exception\CategoryNotEmptyException;
use App\Domain\Forum\Model\Category;
use App\Domain\Forum\ValueObject\CategoryDescription;
use App\Domain\Forum\ValueObject\CategoryId;
use App\Domain\Forum\ValueObject\CategoryName;
use App\Domain\Forum\ValueObject\CategoryPosition;
use App\Domain\SharedKernel\ValueObject\Slug;
use DateTimeImmutable;
use LogicException;
use PHPUnit\Framework\TestCase;

final class CategoryTest extends TestCase
{
    private const string ROOT_ID = '550e8400-e29b-41d4-a716-446655440301';

    private const string OTHER_ROOT_ID = '550e8400-e29b-41d4-a716-446655440302';

    private const string CHILD_ID = '550e8400-e29b-41d4-a716-446655440303';

    public function testCreateBuildsARootCategory(): void
    {
        $now = new DateTimeImmutable('2026-12-20 10:00:00');

        $category = Category::create(
            id: CategoryId::fromString(self::ROOT_ID),
            parent: null,
            name: CategoryName::fromString('Jeux vidéo'),
            slug: Slug::fromString('jeux-video'),
            description: CategoryDescription::fromString('Tout sur les jeux.'),
            position: CategoryPosition::fromInt(2),
            now: $now,
        );

        $this->assertSame(self::ROOT_ID, $category->getId()->toString());
        $this->assertNull($category->getParentId());
        $this->assertTrue($category->isRoot());
        $this->assertSame('Jeux vidéo', $category->getName()->toString());
        $this->assertSame('jeux-video', $category->getSlug()->toString());
        $this->assertSame('Tout sur les jeux.', $category->getDescription()?->toString());
        $this->assertSame(2, $category->getPosition()->toInt());
        $this->assertSame(0, $category->getTopicCount());
        $this->assertSame($now, $category->getCreatedAt());
        $this->assertSame($now, $category->getUpdatedAt());

        $events = $category->getDomainEvents();
        $this->assertCount(1, $events);
        $this->assertInstanceOf(CategoryCreatedEvent::class, $events[0]);
        $this->assertSame(self::ROOT_ID, $events[0]->aggregateId());
        $this->assertSame($now, $events[0]->occurredOn());
    }

    public function testCreateBuildsASubcategoryUnderARoot(): void
    {
        $child = $this->child($this->root(self::ROOT_ID));

        $this->assertSame(self::ROOT_ID, $child->getParentId()?->toString());
        $this->assertFalse($child->isRoot());
    }

    public function testCreateRefusesAThirdLevel(): void
    {
        $child = $this->child($this->root(self::ROOT_ID));

        $this->expectException(CategoryDepthException::class);
        $this->expectExceptionMessage('A subcategory cannot hold subcategories: choose a root category as parent.');

        Category::create(
            id: CategoryId::fromString(self::OTHER_ROOT_ID),
            parent: $child,
            name: CategoryName::fromString('Trop bas'),
            slug: Slug::fromString('trop-bas'),
            description: null,
            position: CategoryPosition::first(),
            now: new DateTimeImmutable(),
        );
    }

    public function testReconstituteRestoresTheStateWithoutEvents(): void
    {
        $createdAt = new DateTimeImmutable('2025-01-01 10:00:00');
        $updatedAt = new DateTimeImmutable('2025-06-01 10:00:00');

        $category = Category::reconstitute(
            id: CategoryId::fromString(self::CHILD_ID),
            parentId: CategoryId::fromString(self::ROOT_ID),
            name: CategoryName::fromString('PC'),
            slug: Slug::fromString('pc'),
            description: null,
            position: CategoryPosition::fromInt(3),
            topicCount: 12,
            createdAt: $createdAt,
            updatedAt: $updatedAt,
        );

        $this->assertSame(self::ROOT_ID, $category->getParentId()?->toString());
        $this->assertNull($category->getDescription());
        $this->assertSame(3, $category->getPosition()->toInt());
        $this->assertSame(12, $category->getTopicCount());
        $this->assertSame($createdAt, $category->getCreatedAt());
        $this->assertSame($updatedAt, $category->getUpdatedAt());
        $this->assertSame([], $category->getDomainEvents());
    }

    public function testReconstituteRefusesANegativeTopicCount(): void
    {
        $this->expectException(LogicException::class);

        Category::reconstitute(
            id: CategoryId::fromString(self::ROOT_ID),
            parentId: null,
            name: CategoryName::fromString('Jeux'),
            slug: Slug::fromString('jeux'),
            description: null,
            position: CategoryPosition::first(),
            topicCount: -1,
            createdAt: new DateTimeImmutable(),
            updatedAt: new DateTimeImmutable(),
        );
    }

    public function testRenameChangesNameAndSlug(): void
    {
        $category = $this->root(self::ROOT_ID);
        $now = new DateTimeImmutable('2026-12-21 10:00:00');

        $category->rename(CategoryName::fromString('Consoles'), Slug::fromString('consoles'), $now);

        $this->assertSame('Consoles', $category->getName()->toString());
        $this->assertSame('consoles', $category->getSlug()->toString());
        $this->assertSame($now, $category->getUpdatedAt());
        $this->assertInstanceOf(CategoryRevisedEvent::class, $category->getDomainEvents()[0]);
    }

    public function testRenameWithoutChangeRecordsNothing(): void
    {
        $category = $this->root(self::ROOT_ID);
        $updatedAt = $category->getUpdatedAt();

        $category->rename(CategoryName::fromString('Jeux'), Slug::fromString('jeux'), new DateTimeImmutable('2026-12-21'));

        $this->assertSame($updatedAt, $category->getUpdatedAt());
        $this->assertSame([], $category->getDomainEvents());
    }

    public function testDescribeChangesAndRemovesTheDescription(): void
    {
        $category = $this->root(self::ROOT_ID);
        $now = new DateTimeImmutable('2026-12-21 10:00:00');

        $category->describe(CategoryDescription::fromString('Nouvelle ligne.'), $now);
        $this->assertSame('Nouvelle ligne.', $category->getDescription()?->toString());
        $this->assertSame($now, $category->getUpdatedAt());

        $category->describe(null, $now);
        $this->assertNull($category->getDescription());
        $this->assertCount(2, $category->getDomainEvents());
        $this->assertInstanceOf(CategoryRevisedEvent::class, $category->getDomainEvents()[1]);
    }

    public function testDescribeWithoutChangeRecordsNothing(): void
    {
        $category = $this->root(self::ROOT_ID);

        $category->describe(null, new DateTimeImmutable('2026-12-21'));
        $category->describe(CategoryDescription::fromString('Une ligne.'), new DateTimeImmutable('2026-12-21'));
        $category->clearDomainEvents();
        $category->describe(CategoryDescription::fromString('Une ligne.'), new DateTimeImmutable('2026-12-22'));

        $this->assertSame([], $category->getDomainEvents());
    }

    public function testMoveUnderPlacesTheCategoryUnderAnotherRoot(): void
    {
        $category = $this->root(self::OTHER_ROOT_ID);
        $now = new DateTimeImmutable('2026-12-21 10:00:00');

        $category->moveUnder($this->root(self::ROOT_ID), false, CategoryPosition::fromInt(4), $now);

        $this->assertSame(self::ROOT_ID, $category->getParentId()?->toString());
        $this->assertSame(4, $category->getPosition()->toInt());
        $this->assertSame($now, $category->getUpdatedAt());

        $event = $category->getDomainEvents()[0];
        $this->assertInstanceOf(CategoryMovedEvent::class, $event);
        $this->assertNull($event->getPreviousParentId());
        $this->assertSame(self::ROOT_ID, $event->getParentId()?->toString());
    }

    public function testMoveUnderNullBringsASubcategoryBackToTheRoot(): void
    {
        $child = $this->child($this->root(self::ROOT_ID));
        $child->clearDomainEvents();

        $child->moveUnder(null, false, CategoryPosition::fromInt(5), new DateTimeImmutable('2026-12-21'));

        $this->assertTrue($child->isRoot());
        $this->assertSame(5, $child->getPosition()->toInt());
        $this->assertInstanceOf(CategoryMovedEvent::class, $child->getDomainEvents()[0]);
    }

    public function testMoveUnderTheSameParentChangesNothing(): void
    {
        $root = $this->root(self::ROOT_ID);
        $child = $this->child($root);
        $child->clearDomainEvents();

        $child->moveUnder($root, false, CategoryPosition::fromInt(9), new DateTimeImmutable('2026-12-21'));

        $this->assertSame(1, $child->getPosition()->toInt());
        $this->assertSame([], $child->getDomainEvents());
    }

    public function testMoveUnderRefusesItself(): void
    {
        $category = $this->root(self::ROOT_ID);

        $this->expectException(CategoryDepthException::class);
        $this->expectExceptionMessage('A category cannot be its own parent.');

        $category->moveUnder($category, false, CategoryPosition::first(), new DateTimeImmutable());
    }

    public function testMoveUnderRefusesASubcategoryAsParent(): void
    {
        $child = $this->child($this->root(self::ROOT_ID));

        $this->expectException(CategoryDepthException::class);
        $this->expectExceptionMessage('A subcategory cannot hold subcategories: choose a root category as parent.');

        $this->root(self::OTHER_ROOT_ID)->moveUnder($child, false, CategoryPosition::first(), new DateTimeImmutable());
    }

    public function testMoveUnderRefusesACategoryThatHasSubcategories(): void
    {
        $this->expectException(CategoryDepthException::class);
        $this->expectExceptionMessage('A category with subcategories cannot become a subcategory itself.');

        $this->root(self::OTHER_ROOT_ID)->moveUnder($this->root(self::ROOT_ID), true, CategoryPosition::first(), new DateTimeImmutable());
    }

    public function testRepositionChangesTheRank(): void
    {
        $category = $this->root(self::ROOT_ID);
        $now = new DateTimeImmutable('2026-12-21 10:00:00');

        $category->reposition(CategoryPosition::fromInt(3), $now);

        $this->assertSame(3, $category->getPosition()->toInt());
        $this->assertSame($now, $category->getUpdatedAt());
        $this->assertInstanceOf(CategoryRepositionedEvent::class, $category->getDomainEvents()[0]);
    }

    public function testRepositionToTheSameRankRecordsNothing(): void
    {
        $category = $this->root(self::ROOT_ID);

        $category->reposition(CategoryPosition::first(), new DateTimeImmutable('2026-12-21'));

        $this->assertSame([], $category->getDomainEvents());
    }

    public function testDeleteRecordsTheFactForAnEmptyCategory(): void
    {
        $category = $this->root(self::ROOT_ID);
        $now = new DateTimeImmutable('2026-12-21 10:00:00');

        $category->delete(false, $now);

        $event = $category->getDomainEvents()[0];
        $this->assertInstanceOf(CategoryDeletedEvent::class, $event);
        $this->assertSame($now, $event->occurredOn());
    }

    public function testDeleteRefusesACategoryWithSubcategories(): void
    {
        $this->expectException(CategoryNotEmptyException::class);
        $this->expectExceptionMessage('A category with subcategories cannot be deleted. Move or delete them first.');

        $this->root(self::ROOT_ID)->delete(true, new DateTimeImmutable());
    }

    public function testDeleteRefusesACategoryWithTopics(): void
    {
        $category = Category::reconstitute(
            id: CategoryId::fromString(self::ROOT_ID),
            parentId: null,
            name: CategoryName::fromString('Jeux'),
            slug: Slug::fromString('jeux'),
            description: null,
            position: CategoryPosition::first(),
            topicCount: 1,
            createdAt: new DateTimeImmutable(),
            updatedAt: new DateTimeImmutable(),
        );

        $this->expectException(CategoryNotEmptyException::class);
        $this->expectExceptionMessage('A category with topics cannot be deleted. Move or delete them first.');

        $category->delete(false, new DateTimeImmutable());
    }

    private function root(string $id): Category
    {
        return Category::reconstitute(
            id: CategoryId::fromString($id),
            parentId: null,
            name: CategoryName::fromString('Jeux'),
            slug: Slug::fromString('jeux'),
            description: null,
            position: CategoryPosition::first(),
            topicCount: 0,
            createdAt: new DateTimeImmutable('2026-01-01 10:00:00'),
            updatedAt: new DateTimeImmutable('2026-01-01 10:00:00'),
        );
    }

    private function child(Category $parent): Category
    {
        return Category::create(
            id: CategoryId::fromString(self::CHILD_ID),
            parent: $parent,
            name: CategoryName::fromString('PC'),
            slug: Slug::fromString('pc'),
            description: null,
            position: CategoryPosition::first(),
            now: new DateTimeImmutable('2026-01-01 10:00:00'),
        );
    }
}
