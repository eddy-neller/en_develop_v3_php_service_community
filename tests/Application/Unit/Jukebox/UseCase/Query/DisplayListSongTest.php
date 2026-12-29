<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Jukebox\UseCase\Query;

use App\Application\Jukebox\UseCase\Query\DisplayListSong\DisplayListSongQuery;
use App\Application\Jukebox\UseCase\Query\DisplayListSong\DisplayListSongQueryHandler;
use App\Tests\Application\Unit\Jukebox\JukeboxIds;
use App\Tests\Application\Unit\Jukebox\JukeboxTestTrait;
use PHPUnit\Framework\TestCase;

final class DisplayListSongTest extends TestCase
{
    use JukeboxTestTrait;

    protected function setUp(): void
    {
        $this->setUpJukebox();
    }

    public function testHandleListsTheNewestFirstByDefault(): void
    {
        $this->storeSong();

        $list = $this->handler()->handle(new DisplayListSongQuery());

        $this->assertSame(1, $list->totalItems);
        $this->assertSame(JukeboxIds::SONG, $list->items[0]->id);
        $this->assertSame(
            ['category' => null, 'includeSubcategories' => false, 'search' => null, 'orderBy' => ['createdAt' => 'DESC'], 'page' => 1, 'itemsPerPage' => 30],
            $this->songs->lastListArguments,
        );
    }

    public function testHandlePassesTheFiltersAndThePage(): void
    {
        $this->handler()->handle(new DisplayListSongQuery('2', '10', ['nbListen' => 'DESC'], JukeboxIds::ROCK, true, ' Law '));

        $this->assertSame(
            ['category' => JukeboxIds::ROCK, 'includeSubcategories' => true, 'search' => 'Law', 'orderBy' => ['nbListen' => 'DESC'], 'page' => 2, 'itemsPerPage' => 10],
            $this->songs->lastListArguments,
        );
    }

    public function testHandleIgnoresABlankSearch(): void
    {
        $this->handler()->handle(new DisplayListSongQuery(search: '  '));

        $this->assertNull($this->songs->lastListArguments['search'] ?? null);
    }

    public function testCacheKeyDependsOnTheFiltersAndTheOrderOfSortFields(): void
    {
        $first = new DisplayListSongQuery(orderBy: ['nbListen' => 'DESC', 'createdAt' => 'ASC'], categoryId: JukeboxIds::ROCK);
        $second = new DisplayListSongQuery(orderBy: ['createdAt' => 'ASC', 'nbListen' => 'DESC'], categoryId: JukeboxIds::ROCK);

        $this->assertNotSame($first->cacheKey(), $second->cacheKey());
        $this->assertNotSame(
            new DisplayListSongQuery(categoryId: JukeboxIds::ROCK)->cacheKey(),
            new DisplayListSongQuery(categoryId: JukeboxIds::ROCK, includeSubcategories: true)->cacheKey(),
        );
        $this->assertNotSame(new DisplayListSongQuery()->cacheKey(), new DisplayListSongQuery(search: 'law')->cacheKey());
        $this->assertStringStartsWith('jukebox-song-list-', $first->cacheKey());
        $this->assertSame(3600, $first->cacheTtl());
        $this->assertSame(['jukebox-songs'], $first->cacheTags());
    }

    private function handler(): DisplayListSongQueryHandler
    {
        return new DisplayListSongQueryHandler($this->songs);
    }
}
