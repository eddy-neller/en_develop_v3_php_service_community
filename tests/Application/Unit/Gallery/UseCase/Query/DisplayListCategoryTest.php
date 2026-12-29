<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Gallery\UseCase\Query;

use App\Application\Gallery\ReadModel\CategoryItem;
use App\Application\Gallery\ReadModel\CategoryList;
use App\Application\Gallery\UseCase\Query\DisplayListCategory\DisplayListCategoryQuery;
use App\Application\Gallery\UseCase\Query\DisplayListCategory\DisplayListCategoryQueryHandler;
use App\Tests\Application\Unit\Gallery\GalleryIds;
use App\Tests\Application\Unit\Gallery\GalleryTestTrait;
use PHPUnit\Framework\TestCase;

final class DisplayListCategoryTest extends TestCase
{
    use GalleryTestTrait;

    protected function setUp(): void
    {
        $this->setUpGallery();
    }

    public function testHandleListsEveryCategoryByTitleByDefault(): void
    {
        $list = $this->list(new DisplayListCategoryQuery());

        $this->assertSame(['Art', 'Nature', 'Oil', 'Painting'], $this->titles($list));
        $this->assertSame(4, $list->totalItems);
        $this->assertSame(1, $list->totalPages);
    }

    public function testHandleFiltersOnTheLevelOrTheParent(): void
    {
        $this->assertSame(['Art', 'Nature'], $this->titles($this->list(new DisplayListCategoryQuery(level: 0))));
        $this->assertSame(['Oil'], $this->titles($this->list(new DisplayListCategoryQuery(parentId: GalleryIds::PAINTING))));
        $this->assertSame([], $this->titles($this->list(new DisplayListCategoryQuery(level: 1, parentId: GalleryIds::NATURE))));
    }

    public function testHandleSearchesTheTitleWithinTheOtherFilters(): void
    {
        $this->assertSame(['Oil'], $this->titles($this->list(new DisplayListCategoryQuery(search: ' oi '))));
        $this->assertSame([], $this->titles($this->list(new DisplayListCategoryQuery(level: 0, search: ' oi '))));
    }

    public function testHandleSearchesTheDescriptionToo(): void
    {
        $this->categories->add($this->category(GalleryIds::NATURE, 'Nature', null, 0, 'En plein été.'));

        $this->assertSame(['Nature'], $this->titles($this->list(new DisplayListCategoryQuery(search: 'ETE'))));
    }

    public function testHandleSortsOnComputedFields(): void
    {
        $byTotal = $this->list(new DisplayListCategoryQuery(orderBy: ['nbImageTotal' => 'DESC']));
        $byLevel = $this->list(new DisplayListCategoryQuery(orderBy: ['unknown' => 'ASC', 'level' => 'DESC', 'title' => 'ASC']));
        $byCount = $this->list(new DisplayListCategoryQuery(orderBy: ['nbImage' => 'ASC']));
        $byDate = $this->list(new DisplayListCategoryQuery(orderBy: ['createdAt' => 'ASC']));

        $this->assertSame(['Art', 'Painting', 'Oil', 'Nature'], $this->titles($byTotal));
        $this->assertSame(['Oil', 'Painting', 'Art', 'Nature'], $this->titles($byLevel));
        $this->assertSame(['Nature', 'Art', 'Painting', 'Oil'], $this->titles($byCount));
        // Même date partout : l'identifiant départage.
        $this->assertSame(['Art', 'Painting', 'Oil', 'Nature'], $this->titles($byDate));
    }

    public function testHandlePaginates(): void
    {
        $list = $this->list(new DisplayListCategoryQuery('2', '3'));

        $this->assertSame(['Painting'], $this->titles($list));
        $this->assertSame(4, $list->totalItems);
        $this->assertSame(2, $list->totalPages);
    }

    /**
     * Les mêmes champs dans un autre ordre donnent une autre liste : une clé commune servirait l'une
     * pour l'autre.
     */
    public function testCacheKeyDependsOnTheOrderOfSortFields(): void
    {
        $first = new DisplayListCategoryQuery(orderBy: ['title' => 'ASC', 'level' => 'DESC']);
        $second = new DisplayListCategoryQuery(orderBy: ['level' => 'DESC', 'title' => 'ASC']);

        $this->assertNotSame($first->cacheKey(), $second->cacheKey());
        $this->assertNotSame($first->cacheKey(), new DisplayListCategoryQuery(level: 0)->cacheKey());
        $this->assertNotSame(new DisplayListCategoryQuery(level: 0)->cacheKey(), new DisplayListCategoryQuery(parentId: GalleryIds::ART)->cacheKey());
        $this->assertNotSame($first->cacheKey(), new DisplayListCategoryQuery(orderBy: ['title' => 'ASC', 'level' => 'DESC'], search: 'a')->cacheKey());
        $this->assertStringStartsWith('gallery-category-list-', $first->cacheKey());
        $this->assertSame(3600, $first->cacheTtl());
        $this->assertSame(['gallery'], $first->cacheTags());
    }

    private function list(DisplayListCategoryQuery $query): CategoryList
    {
        return new DisplayListCategoryQueryHandler($this->categories)->handle($query);
    }

    /**
     * @return list<string>
     */
    private function titles(CategoryList $list): array
    {
        return array_map(static fn (CategoryItem $item): string => $item->title, $list->items);
    }
}
