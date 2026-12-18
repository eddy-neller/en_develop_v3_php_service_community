<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Jukebox\UseCase\Command;

use App\Application\Jukebox\Port\SongAudioStorageInterface;
use App\Application\Jukebox\UseCase\Command\DeleteSong\DeleteSongCommand;
use App\Application\Jukebox\UseCase\Command\DeleteSong\DeleteSongCommandHandler;
use App\Domain\Jukebox\Event\SongDeletedEvent;
use App\Domain\Jukebox\Exception\JukeboxSongEditDeniedException;
use App\Domain\Jukebox\Exception\SongNotFoundException;
use App\Tests\Application\Unit\Jukebox\JukeboxIds;
use App\Tests\Application\Unit\Jukebox\JukeboxTestTrait;
use PHPUnit\Framework\TestCase;

final class DeleteSongTest extends TestCase
{
    use JukeboxTestTrait;

    protected function setUp(): void
    {
        $this->setUpJukebox();
    }

    public function testTheOwnerDeletesTheSongAndItsFile(): void
    {
        $this->storeSong();
        $storage = $this->createMock(SongAudioStorageInterface::class);
        $storage->expects($this->once())->method('remove')->with('old.mp3');

        $this->handler($storage)->handle(new DeleteSongCommand(JukeboxIds::SONG, JukeboxIds::MODERATOR, false));

        $this->assertSame([], $this->songs->songs);
        $this->assertSame([SongDeletedEvent::class], $this->eventBus->publishedClasses());
    }

    public function testAnotherModeratorIsDeniedAndTheFileStays(): void
    {
        $this->storeSong();
        $storage = $this->createMock(SongAudioStorageInterface::class);
        $storage->expects($this->never())->method('remove');

        $this->expectException(JukeboxSongEditDeniedException::class);

        $this->handler($storage)->handle(new DeleteSongCommand(JukeboxIds::SONG, JukeboxIds::OTHER_MODERATOR, false));
    }

    public function testAnUnknownSongIsRefused(): void
    {
        $this->expectException(SongNotFoundException::class);

        $this->handler($this->createStub(SongAudioStorageInterface::class))->handle(new DeleteSongCommand(JukeboxIds::SONG, null, true));
    }

    private function handler(SongAudioStorageInterface $storage): DeleteSongCommandHandler
    {
        return new DeleteSongCommandHandler($this->songs, $storage, $this->clock(), $this->transactional(), $this->eventBus);
    }
}
