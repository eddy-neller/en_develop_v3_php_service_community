<?php

declare(strict_types=1);

namespace App\Tests\Domain\Gallery\Unit\Model;

use App\Domain\Gallery\Event\CategoryCreatedEvent;
use App\Domain\Gallery\Event\CategoryDeletedEvent;
use App\Domain\Gallery\Event\CategoryMovedEvent;
use App\Domain\Gallery\Event\CategoryRevisedEvent;
use App\Domain\Gallery\Exception\CategoryCycleException;
use App\Domain\Gallery\Exception\CategoryNotEmptyException;
use App\Domain\Gallery\Model\Category;
use App\Domain\Gallery\ValueObject\CategoryDescription;
use App\Domain\Gallery\ValueObject\CategoryId;
use App\Domain\Gallery\ValueObject\CategoryTitle;
use App\Domain\SharedKernel\Tree\Tree;
use App\Domain\SharedKernel\Tree\TreeNode;
use App\Domain\SharedKernel\ValueObject\Slug;
use DateTimeImmutable;
use LogicException;
use PHPUnit\Framework\TestCase;

final class CategoryTest extends TestCase
{
    private const string ART = '550e8400-e29b-41d4-a716-446655440001';

    private const string PAINTING = '550e8400-e29b-41d4-a716-446655440002';

    private const string OIL = '550e8400-e29b-41d4-a716-446655440003';

    private const string NATURE = '550e8400-e29b-41d4-a716-446655440004';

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
            id: CategoryId::fromString(self::OIL),
            title: CategoryTitle::fromString('Huile'),
            slug: Slug::fromString('huile'),
            description: CategoryDescription::fromString("Peinture à l'huile."),
            parentId: CategoryId::fromString(self::PAINTING),
            now: $this->now,
        );

        $this->assertSame(self::OIL, $category->getId()->toString());
        $this->assertSame('Huile', $category->getTitle()->toString());
        $this->assertSame('huile', $category->getSlug()->toString());
        $this->assertSame("Peinture à l'huile.", $category->getDescription()?->toString());
        $this->assertSame(self::PAINTING, $category->getParentId()?->toString());
        $this->assertSame($this->now, $category->getCreatedAt());
        $this->assertSame($this->now, $category->getUpdatedAt());
        $this->assertSame(0, $category->getImageCount());

        $events = $category->releaseEvents();
        $this->assertCount(1, $events);
        $this->assertInstanceOf(CategoryCreatedEvent::class, $events[0]);
    }

    public function testReconstituteRecordsNothing(): void
    {
        $category = $this->oil(5);

        $this->assertSame(5, $category->getImageCount());
        $this->assertSame($this->createdAt, $category->getCreatedAt());
        $this->assertNull($category->getDescription());
        $this->assertSame([], $category->getDomainEvents());
    }

    public function testRetitleChangesTheTitleAndItsSlug(): void
    {
        $category = $this->oil();

        $category->retitle(CategoryTitle::fromString("Peinture à l'huile"), Slug::fromString('peinture-a-l-huile'), $this->now);

        $this->assertSame("Peinture à l'huile", $category->getTitle()->toString());
        $this->assertSame('peinture-a-l-huile', $category->getSlug()->toString());
        $this->assertSame($this->now, $category->getUpdatedAt());
        $this->assertInstanceOf(CategoryRevisedEvent::class, $category->releaseEvents()[0]);
    }

    public function testRetitleToTheSameTitleRecordsNothing(): void
    {
        $category = $this->oil();

        $category->retitle(CategoryTitle::fromString('Huile'), Slug::fromString('huile'), $this->now);

        $this->assertSame($this->createdAt, $category->getUpdatedAt());
        $this->assertSame([], $category->releaseEvents());
    }

    public function testDescribeSetsThenRemovesTheDescription(): void
    {
        $category = $this->oil();

        $category->describe(CategoryDescription::fromString("Peinture à l'huile."), $this->now);
        $this->assertSame("Peinture à l'huile.", $category->getDescription()?->toString());

        $category->describe(null, $this->now);
        $this->assertNull($category->getDescription());

        $this->assertCount(2, $category->releaseEvents());
    }

    public function testDescribeWithTheSameDescriptionRecordsNothing(): void
    {
        $category = $this->oil();
        $category->describe(null, $this->now);

        $category->describe(CategoryDescription::fromString('Huile.'), $this->now);
        $category->releaseEvents();
        $category->describe(CategoryDescription::fromString(' Huile. '), $this->now);

        $this->assertSame([], $category->releaseEvents());
    }

    public function testMoveUnderAnotherParent(): void
    {
        $category = $this->oil();

        $category->moveUnder(CategoryId::fromString(self::NATURE), $this->tree(), $this->now);

        $this->assertSame(self::NATURE, $category->getParentId()?->toString());
        $this->assertSame($this->now, $category->getUpdatedAt());
        $event = $category->releaseEvents()[0];
        $this->assertInstanceOf(CategoryMovedEvent::class, $event);
        $this->assertSame(self::PAINTING, $event->getPreviousParentId()?->toString());
        $this->assertSame(self::NATURE, $event->getParentId()?->toString());
    }

    public function testMoveToTheRoot(): void
    {
        $category = $this->oil();

        $category->moveUnder(null, $this->tree(), $this->now);

        $this->assertNull($category->getParentId());
        $this->assertCount(1, $category->releaseEvents());
    }

    public function testMoveUnderTheSameParentRecordsNothing(): void
    {
        $category = $this->oil();

        $category->moveUnder(CategoryId::fromString(self::PAINTING), $this->tree(), $this->now);

        $this->assertSame($this->createdAt, $category->getUpdatedAt());
        $this->assertSame([], $category->releaseEvents());
    }

    public function testARootStaysARoot(): void
    {
        $art = Category::reconstitute(
            CategoryId::fromString(self::ART),
            CategoryTitle::fromString('Art'),
            Slug::fromString('art'),
            null,
            null,
            0,
            $this->createdAt,
            $this->createdAt,
        );

        $art->moveUnder(null, $this->tree(), $this->now);

        $this->assertSame([], $art->releaseEvents());
    }

    public function testMoveUnderADescendantIsRefused(): void
    {
        $art = Category::reconstitute(
            CategoryId::fromString(self::ART),
            CategoryTitle::fromString('Art'),
            Slug::fromString('art'),
            null,
            null,
            0,
            $this->createdAt,
            $this->createdAt,
        );

        $this->expectException(CategoryCycleException::class);
        $this->expectExceptionMessage('A category cannot be moved under itself or one of its subcategories.');

        $art->moveUnder(CategoryId::fromString(self::OIL), $this->tree(), $this->now);
    }

    public function testMoveUnderItselfIsRefused(): void
    {
        $this->expectException(CategoryCycleException::class);

        $this->oil()->moveUnder(CategoryId::fromString(self::OIL), $this->tree(), $this->now);
    }

    public function testDeleteAnEmptyCategory(): void
    {
        $category = $this->oil();

        $category->delete($this->tree(), $this->now);

        $this->assertInstanceOf(CategoryDeletedEvent::class, $category->releaseEvents()[0]);
    }

    public function testDeleteIsRefusedWithSubcategories(): void
    {
        $this->expectException(CategoryNotEmptyException::class);
        $this->expectExceptionMessage('A category with subcategories cannot be deleted. Move or delete them first.');

        $this->oil(3)->delete($this->tree(self::OIL), $this->now);
    }

    public function testReconstituteRefusesANegativeImageCount(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('A category cannot hold -1 images.');

        $this->oil(-1);
    }

    public function testDeleteIsRefusedWithImages(): void
    {
        $this->expectException(CategoryNotEmptyException::class);
        $this->expectExceptionMessage('A category with images cannot be deleted. Move or delete them first.');

        $this->oil(3)->delete($this->tree(), $this->now);
    }

    private function oil(int $imageCount = 0): Category
    {
        return Category::reconstitute(
            id: CategoryId::fromString(self::OIL),
            title: CategoryTitle::fromString('Huile'),
            slug: Slug::fromString('huile'),
            description: null,
            parentId: CategoryId::fromString(self::PAINTING),
            imageCount: $imageCount,
            createdAt: $this->createdAt,
            updatedAt: $this->createdAt,
        );
    }

    /**
     * art > painting > oil ; nature. `$withChildUnder` ajoute une sous-catégorie à ce nœud.
     */
    private function tree(?string $withChildUnder = null): Tree
    {
        $nodes = [
            new TreeNode(self::ART, null),
            new TreeNode(self::PAINTING, self::ART),
            new TreeNode(self::OIL, self::PAINTING),
            new TreeNode(self::NATURE, null),
        ];

        if (null !== $withChildUnder) {
            $nodes[] = new TreeNode('550e8400-e29b-41d4-a716-446655440099', $withChildUnder);
        }

        return Tree::fromNodes($nodes);
    }
}
