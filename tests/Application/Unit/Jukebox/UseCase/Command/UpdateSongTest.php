<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Jukebox\UseCase\Command;

use App\Application\Jukebox\UseCase\Command\UpdateSong\UpdateSongCommand;
use App\Application\Jukebox\UseCase\Command\UpdateSong\UpdateSongCommandHandler;
use App\Domain\Jukebox\Event\SongMovedEvent;
use App\Domain\Jukebox\Event\SongRenamedEvent;
use App\Domain\Jukebox\Exception\CategoryNotFoundException;
use App\Domain\Jukebox\Exception\InvalidSongTitleException;
use App\Domain\Jukebox\Exception\JukeboxSongEditDeniedException;
use App\Domain\Jukebox\Exception\SongNotFoundException;
use App\Tests\Application\Unit\Jukebox\JukeboxIds;
use App\Tests\Application\Unit\Jukebox\JukeboxTestTrait;
use PHPUnit\Framework\TestCase;

final class UpdateSongTest extends TestCase
{
    use JukeboxTestTrait;

    protected function setUp(): void
    {
        $this->setUpJukebox();
    }

    public function testTheOwnerMovesTheSong(): void
    {
        $this->storeSong();

        $item = $this->handler()->handle(new UpdateSongCommand(JukeboxIds::SONG, JukeboxIds::MODERATOR, false, categoryId: JukeboxIds::JAZZ));

        $this->assertSame(JukeboxIds::JAZZ, $item->categoryId);
        $this->assertSame('Get Wild', $item->title);
        $this->assertSame([SongMovedEvent::class], $this->eventBus->publishedClasses());
    }

    public function testTheOwnerRenamesTheSongWithoutMovingIt(): void
    {
        $this->storeSong();

        $item = $this->handler()->handle(new UpdateSongCommand(JukeboxIds::SONG, JukeboxIds::MODERATOR, false, title: 'Get Wild (Second Version)'));

        $this->assertSame('Get Wild (Second Version)', $item->title);
        $this->assertSame(JukeboxIds::HEAVY, $item->categoryId);
        $this->assertSame([SongRenamedEvent::class], $this->eventBus->publishedClasses());
    }

    public function testTheAdministratorRenamesAndMovesAnySong(): void
    {
        $this->storeSong(null);

        $item = $this->handler()->handle(new UpdateSongCommand(JukeboxIds::SONG, null, true, 'Without You', JukeboxIds::ROCK));

        $this->assertSame(['Without You', JukeboxIds::ROCK], [$item->title, $item->categoryId]);
        $this->assertSame([SongRenamedEvent::class, SongMovedEvent::class], $this->eventBus->publishedClasses());
    }

    public function testAnInvalidTitleIsRefusedBeforeAnyLookup(): void
    {
        $this->expectException(InvalidSongTitleException::class);

        $this->handler()->handle(new UpdateSongCommand(JukeboxIds::UNKNOWN, null, true, 'A'));
    }

    public function testAnotherModeratorIsDenied(): void
    {
        $this->storeSong();

        $this->expectException(JukeboxSongEditDeniedException::class);

        $this->handler()->handle(new UpdateSongCommand(JukeboxIds::SONG, JukeboxIds::OTHER_MODERATOR, false, categoryId: JukeboxIds::JAZZ));
    }

    public function testAnUnknownCategoryIsRefused(): void
    {
        $this->storeSong();

        $this->expectException(CategoryNotFoundException::class);

        $this->handler()->handle(new UpdateSongCommand(JukeboxIds::SONG, null, true, categoryId: JukeboxIds::UNKNOWN));
    }

    public function testAnUnknownSongIsRefused(): void
    {
        $this->expectException(SongNotFoundException::class);

        $this->handler()->handle(new UpdateSongCommand(JukeboxIds::SONG, null, true, categoryId: JukeboxIds::JAZZ));
    }

    private function handler(): UpdateSongCommandHandler
    {
        return new UpdateSongCommandHandler($this->songs, $this->categories, $this->clock(), $this->transactional(), $this->eventBus);
    }
}
