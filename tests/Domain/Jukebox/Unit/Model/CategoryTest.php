<?php

declare(strict_types=1);

namespace App\Tests\Domain\Jukebox\Unit\Model;

use App\Domain\Jukebox\Event\CategoryCreatedEvent;
use App\Domain\Jukebox\Event\CategoryDeletedEvent;
use App\Domain\Jukebox\Event\CategoryMovedEvent;
use App\Domain\Jukebox\Event\CategoryRevisedEvent;
use App\Domain\Jukebox\Exception\CategoryCycleException;
use App\Domain\Jukebox\Exception\CategoryNotEmptyException;
use App\Domain\Jukebox\Model\Category;
use App\Domain\Jukebox\ValueObject\CategoryDescription;
use App\Domain\Jukebox\ValueObject\CategoryId;
use App\Domain\Jukebox\ValueObject\CategoryTitle;
use App\Domain\SharedKernel\Tree\Tree;
use App\Domain\SharedKernel\Tree\TreeNode;
use App\Domain\SharedKernel\ValueObject\Slug;
use DateTimeImmutable;
use LogicException;
use PHPUnit\Framework\TestCase;

final class CategoryTest extends TestCase
{
    private const string ROCK = '550e8400-e29b-41d4-a716-446655440001';

    private const string METAL = '550e8400-e29b-41d4-a716-446655440002';

    private const string HEAVY = '550e8400-e29b-41d4-a716-446655440003';

    private const string JAZZ = '550e8400-e29b-41d4-a716-446655440004';

    private DateTimeImmutable $createdAt;

    private DateTimeImmutable $now;

    protected function setUp(): void
    {
        $this->createdAt = new DateTimeImmutable('2026-01-01 10:00:00');
        $this->now = new DateTimeImmutable('2026-12-18 10:00:00');
    }

    public function testCreateRecordsTheFact(): void
    {
        $category = Category::create(
            id: CategoryId::fromString(self::HEAVY),
            title: CategoryTitle::fromString('Heavy metal'),
            slug: Slug::fromString('heavy-metal'),
            description: CategoryDescription::fromString('Le heavy metal des années 80.'),
            parentId: CategoryId::fromString(self::METAL),
            now: $this->now,
        );

        $this->assertSame(self::HEAVY, $category->getId()->toString());
        $this->assertSame('Heavy metal', $category->getTitle()->toString());
        $this->assertSame('heavy-metal', $category->getSlug()->toString());
        $this->assertSame('Le heavy metal des années 80.', $category->getDescription()?->toString());
        $this->assertSame(self::METAL, $category->getParentId()?->toString());
        $this->assertSame($this->now, $category->getCreatedAt());
        $this->assertSame($this->now, $category->getUpdatedAt());
        $this->assertSame(0, $category->getSongCount());

        $events = $category->releaseEvents();
        $this->assertCount(1, $events);
        $this->assertInstanceOf(CategoryCreatedEvent::class, $events[0]);
    }

    public function testReconstituteRecordsNothing(): void
    {
        $category = $this->heavy(5);

        $this->assertSame(5, $category->getSongCount());
        $this->assertSame($this->createdAt, $category->getCreatedAt());
        $this->assertNull($category->getDescription());
        $this->assertSame([], $category->getDomainEvents());
    }

    public function testRetitleChangesTheTitleAndItsSlug(): void
    {
        $category = $this->heavy();

        $category->retitle(CategoryTitle::fromString('Heavy metal britannique'), Slug::fromString('heavy-metal-britannique'), $this->now);

        $this->assertSame('Heavy metal britannique', $category->getTitle()->toString());
        $this->assertSame('heavy-metal-britannique', $category->getSlug()->toString());
        $this->assertSame($this->now, $category->getUpdatedAt());
        $this->assertInstanceOf(CategoryRevisedEvent::class, $category->releaseEvents()[0]);
    }

    public function testRetitleToTheSameTitleRecordsNothing(): void
    {
        $category = $this->heavy();

        $category->retitle(CategoryTitle::fromString('Heavy metal'), Slug::fromString('heavy-metal'), $this->now);

        $this->assertSame($this->createdAt, $category->getUpdatedAt());
        $this->assertSame([], $category->releaseEvents());
    }

    public function testDescribeSetsThenRemovesTheDescription(): void
    {
        $category = $this->heavy();

        $category->describe(CategoryDescription::fromString('Le heavy metal des années 80.'), $this->now);
        $this->assertSame('Le heavy metal des années 80.', $category->getDescription()?->toString());

        $category->describe(null, $this->now);
        $this->assertNull($category->getDescription());

        $this->assertCount(2, $category->releaseEvents());
    }

    public function testDescribeWithTheSameDescriptionRecordsNothing(): void
    {
        $category = $this->heavy();
        $category->describe(null, $this->now);

        $category->describe(CategoryDescription::fromString('Années 80.'), $this->now);
        $category->releaseEvents();
        $category->describe(CategoryDescription::fromString(' Années 80. '), $this->now);

        $this->assertSame([], $category->releaseEvents());
    }

    public function testMoveUnderAnotherParent(): void
    {
        $category = $this->heavy();

        $category->moveUnder(CategoryId::fromString(self::JAZZ), $this->tree(), $this->now);

        $this->assertSame(self::JAZZ, $category->getParentId()?->toString());
        $this->assertSame($this->now, $category->getUpdatedAt());
        $event = $category->releaseEvents()[0];
        $this->assertInstanceOf(CategoryMovedEvent::class, $event);
        $this->assertSame(self::METAL, $event->getPreviousParentId()?->toString());
        $this->assertSame(self::JAZZ, $event->getParentId()?->toString());
    }

    public function testMoveToTheRoot(): void
    {
        $category = $this->heavy();

        $category->moveUnder(null, $this->tree(), $this->now);

        $this->assertNull($category->getParentId());
        $this->assertCount(1, $category->releaseEvents());
    }

    public function testMoveUnderTheSameParentRecordsNothing(): void
    {
        $category = $this->heavy();

        $category->moveUnder(CategoryId::fromString(self::METAL), $this->tree(), $this->now);

        $this->assertSame($this->createdAt, $category->getUpdatedAt());
        $this->assertSame([], $category->releaseEvents());
    }

    public function testARootStaysARoot(): void
    {
        $rock = Category::reconstitute(
            CategoryId::fromString(self::ROCK),
            CategoryTitle::fromString('Rock'),
            Slug::fromString('rock'),
            null,
            null,
            0,
            $this->createdAt,
            $this->createdAt,
        );

        $rock->moveUnder(null, $this->tree(), $this->now);

        $this->assertSame([], $rock->releaseEvents());
    }

    public function testMoveUnderADescendantIsRefused(): void
    {
        $rock = Category::reconstitute(
            CategoryId::fromString(self::ROCK),
            CategoryTitle::fromString('Rock'),
            Slug::fromString('rock'),
            null,
            null,
            0,
            $this->createdAt,
            $this->createdAt,
        );

        $this->expectException(CategoryCycleException::class);
        $this->expectExceptionMessage('A category cannot be moved under itself or one of its subcategories.');

        $rock->moveUnder(CategoryId::fromString(self::HEAVY), $this->tree(), $this->now);
    }

    public function testMoveUnderItselfIsRefused(): void
    {
        $this->expectException(CategoryCycleException::class);

        $this->heavy()->moveUnder(CategoryId::fromString(self::HEAVY), $this->tree(), $this->now);
    }

    public function testDeleteAnEmptyCategory(): void
    {
        $category = $this->heavy();

        $category->delete($this->tree(), $this->now);

        $this->assertInstanceOf(CategoryDeletedEvent::class, $category->releaseEvents()[0]);
    }

    public function testDeleteIsRefusedWithSubcategories(): void
    {
        $this->expectException(CategoryNotEmptyException::class);
        $this->expectExceptionMessage('A category with subcategories cannot be deleted. Move or delete them first.');

        $this->heavy(3)->delete($this->tree(self::HEAVY), $this->now);
    }

    public function testReconstituteRefusesANegativeSongCount(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('A category cannot hold -1 songs.');

        $this->heavy(-1);
    }

    public function testDeleteIsRefusedWithSongs(): void
    {
        $this->expectException(CategoryNotEmptyException::class);
        $this->expectExceptionMessage('A category with songs cannot be deleted. Move or delete them first.');

        $this->heavy(3)->delete($this->tree(), $this->now);
    }

    private function heavy(int $songCount = 0): Category
    {
        return Category::reconstitute(
            id: CategoryId::fromString(self::HEAVY),
            title: CategoryTitle::fromString('Heavy metal'),
            slug: Slug::fromString('heavy-metal'),
            description: null,
            parentId: CategoryId::fromString(self::METAL),
            songCount: $songCount,
            createdAt: $this->createdAt,
            updatedAt: $this->createdAt,
        );
    }

    /**
     * rock > metal > heavy metal ; jazz. `$withChildUnder` ajoute une sous-catégorie à ce nœud.
     */
    private function tree(?string $withChildUnder = null): Tree
    {
        $nodes = [
            new TreeNode(self::ROCK, null),
            new TreeNode(self::METAL, self::ROCK),
            new TreeNode(self::HEAVY, self::METAL),
            new TreeNode(self::JAZZ, null),
        ];

        if (null !== $withChildUnder) {
            $nodes[] = new TreeNode('550e8400-e29b-41d4-a716-446655440099', $withChildUnder);
        }

        return Tree::fromNodes($nodes);
    }
}
