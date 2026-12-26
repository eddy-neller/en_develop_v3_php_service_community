<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Jukebox\UseCase\Query;

use App\Application\Jukebox\UseCase\Query\DisplayCategorySongs\DisplayCategorySongsQuery;
use App\Application\Jukebox\UseCase\Query\DisplayCategorySongs\DisplayCategorySongsQueryHandler;
use App\Domain\Jukebox\Exception\CategoryNotFoundException;
use App\Tests\Application\Unit\Jukebox\JukeboxIds;
use App\Tests\Application\Unit\Jukebox\JukeboxTestTrait;
use PHPUnit\Framework\TestCase;

final class DisplayCategorySongsTest extends TestCase
{
    use JukeboxTestTrait;

    protected function setUp(): void
    {
        $this->setUpJukebox();
    }

    public function testHandleListsTheSongsOfTheCategory(): void
    {
        $this->storeSong(JukeboxIds::HEAVY);

        $songs = $this->handler()->handle(new DisplayCategorySongsQuery(JukeboxIds::HEAVY));

        $this->assertCount(1, $songs);
        $this->assertSame(JukeboxIds::SONG, $songs[0]->id);
        $this->assertSame([], $this->handler()->handle(new DisplayCategorySongsQuery(JukeboxIds::METAL)));
    }

    public function testHandleRefusesAnUnknownCategory(): void
    {
        $this->expectException(CategoryNotFoundException::class);

        $this->handler()->handle(new DisplayCategorySongsQuery(JukeboxIds::UNKNOWN));
    }

    public function testTheListIsPurgedWithTheSongsAndTheCategories(): void
    {
        $query = new DisplayCategorySongsQuery(JukeboxIds::HEAVY);

        $this->assertSame('jukebox-category-songs-' . JukeboxIds::HEAVY, $query->cacheKey());
        $this->assertSame(3600, $query->cacheTtl());
        $this->assertSame(['jukebox-songs', 'jukebox'], $query->cacheTags());
    }

    private function handler(): DisplayCategorySongsQueryHandler
    {
        return new DisplayCategorySongsQueryHandler($this->categories, $this->songs);
    }
}
