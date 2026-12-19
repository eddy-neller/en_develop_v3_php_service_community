<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Jukebox\UseCase\Query;

use App\Application\Jukebox\UseCase\Query\DisplaySong\DisplaySongQuery;
use App\Application\Jukebox\UseCase\Query\DisplaySong\DisplaySongQueryHandler;
use App\Domain\Jukebox\Exception\SongNotFoundException;
use App\Tests\Application\Unit\Jukebox\JukeboxIds;
use App\Tests\Application\Unit\Jukebox\JukeboxTestTrait;
use PHPUnit\Framework\TestCase;

final class DisplaySongTest extends TestCase
{
    use JukeboxTestTrait;

    protected function setUp(): void
    {
        $this->setUpJukebox();
    }

    public function testHandleDescribesTheSong(): void
    {
        $this->storeSong();

        $item = new DisplaySongQueryHandler($this->songs)->handle(new DisplaySongQuery(JukeboxIds::SONG));

        $this->assertSame(JukeboxIds::SONG, $item->id);
        $this->assertSame('Get Wild', $item->title);
        $this->assertSame('old.mp3', $item->fileName);
        $this->assertSame([238837, 1934944, 7], [$item->msDuration, $item->weight, $item->listenCount]);
    }

    public function testHandleRefusesAnUnknownSong(): void
    {
        $this->expectException(SongNotFoundException::class);

        new DisplaySongQueryHandler($this->songs)->handle(new DisplaySongQuery(JukeboxIds::SONG));
    }

    public function testCacheMetadata(): void
    {
        $query = new DisplaySongQuery(JukeboxIds::SONG);

        $this->assertSame('jukebox-song-item-' . JukeboxIds::SONG, $query->cacheKey());
        $this->assertSame(3600, $query->cacheTtl());
        $this->assertSame(['jukebox-songs'], $query->cacheTags());
    }
}
