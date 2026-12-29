<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Jukebox\UseCase\Query;

use App\Application\Jukebox\ReadModel\CategoryItem;
use App\Application\Jukebox\ReadModel\CategoryList;
use App\Application\Jukebox\UseCase\Query\DisplayListCategory\DisplayListCategoryQuery;
use App\Application\Jukebox\UseCase\Query\DisplayListCategory\DisplayListCategoryQueryHandler;
use App\Tests\Application\Unit\Jukebox\JukeboxIds;
use App\Tests\Application\Unit\Jukebox\JukeboxTestTrait;
use PHPUnit\Framework\TestCase;

final class DisplayListCategoryTest extends TestCase
{
    use JukeboxTestTrait;

    protected function setUp(): void
    {
        $this->setUpJukebox();
    }

    public function testHandleListsEveryCategoryByTitleByDefault(): void
    {
        $list = $this->list(new DisplayListCategoryQuery());

        $this->assertSame(['Heavy', 'Jazz', 'Metal', 'Rock'], $this->titles($list));
        $this->assertSame(4, $list->totalItems);
        $this->assertSame(1, $list->totalPages);
    }

    public function testHandleFiltersOnTheLevelOrTheParent(): void
    {
        $this->assertSame(['Jazz', 'Rock'], $this->titles($this->list(new DisplayListCategoryQuery(level: 0))));
        $this->assertSame(['Heavy'], $this->titles($this->list(new DisplayListCategoryQuery(parentId: JukeboxIds::METAL))));
        $this->assertSame([], $this->titles($this->list(new DisplayListCategoryQuery(level: 1, parentId: JukeboxIds::JAZZ))));
    }

    public function testHandleSearchesTheTitleWithinTheOtherFilters(): void
    {
        $this->assertSame(['Heavy'], $this->titles($this->list(new DisplayListCategoryQuery(search: ' HEA '))));
        $this->assertSame([], $this->titles($this->list(new DisplayListCategoryQuery(level: 0, search: ' HEA '))));
    }

    public function testHandleSearchesTheDescriptionToo(): void
    {
        $this->categories->add($this->category(JukeboxIds::JAZZ, 'Jazz', null, 0, 'En plein été.'));

        $this->assertSame(['Jazz'], $this->titles($this->list(new DisplayListCategoryQuery(search: 'ETE'))));
    }

    public function testHandleSortsOnComputedFields(): void
    {
        $byTotal = $this->list(new DisplayListCategoryQuery(orderBy: ['nbSongTotal' => 'DESC']));
        $byLevel = $this->list(new DisplayListCategoryQuery(orderBy: ['unknown' => 'ASC', 'level' => 'DESC', 'title' => 'ASC']));
        $byCount = $this->list(new DisplayListCategoryQuery(orderBy: ['nbSong' => 'ASC']));
        $byDate = $this->list(new DisplayListCategoryQuery(orderBy: ['createdAt' => 'ASC']));

        $this->assertSame(['Rock', 'Metal', 'Heavy', 'Jazz'], $this->titles($byTotal));
        $this->assertSame(['Heavy', 'Metal', 'Jazz', 'Rock'], $this->titles($byLevel));
        $this->assertSame(['Jazz', 'Rock', 'Metal', 'Heavy'], $this->titles($byCount));
        // Même date partout : l'identifiant départage.
        $this->assertSame(['Rock', 'Metal', 'Heavy', 'Jazz'], $this->titles($byDate));
    }

    public function testHandlePaginates(): void
    {
        $list = $this->list(new DisplayListCategoryQuery('2', '3'));

        $this->assertSame(['Rock'], $this->titles($list));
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
        $this->assertNotSame(new DisplayListCategoryQuery(level: 0)->cacheKey(), new DisplayListCategoryQuery(parentId: JukeboxIds::ROCK)->cacheKey());
        $this->assertNotSame($first->cacheKey(), new DisplayListCategoryQuery(orderBy: ['title' => 'ASC', 'level' => 'DESC'], search: 'a')->cacheKey());
        $this->assertStringStartsWith('jukebox-category-list-', $first->cacheKey());
        $this->assertSame(3600, $first->cacheTtl());
        $this->assertSame(['jukebox'], $first->cacheTags());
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
