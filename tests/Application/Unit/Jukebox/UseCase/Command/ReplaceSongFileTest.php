<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Jukebox\UseCase\Command;

use App\Application\Jukebox\Port\SongAudioReaderInterface;
use App\Application\Jukebox\Port\SongAudioStorageInterface;
use App\Application\Jukebox\UseCase\Command\ReplaceSongFile\ReplaceSongFileCommand;
use App\Application\Jukebox\UseCase\Command\ReplaceSongFile\ReplaceSongFileCommandHandler;
use App\Application\Shared\Port\FileInterface;
use App\Domain\Jukebox\Event\SongFileReplacedEvent;
use App\Domain\Jukebox\Exception\JukeboxSongEditDeniedException;
use App\Domain\Jukebox\Exception\SongNotFoundException;
use App\Tests\Application\Unit\Jukebox\JukeboxIds;
use App\Tests\Application\Unit\Jukebox\JukeboxTestTrait;
use PHPUnit\Framework\TestCase;

final class ReplaceSongFileTest extends TestCase
{
    use JukeboxTestTrait;

    private FileInterface $file;

    protected function setUp(): void
    {
        $this->setUpJukebox();
        $file = $this->createStub(FileInterface::class);
        $file->method('getSize')->willReturn(1024);
        $this->file = $file;
    }

    public function testTheOwnerReplacesTheFileAndTheOldOneIsRemovedAfterwards(): void
    {
        $this->storeSong();
        $storage = $this->createMock(SongAudioStorageInterface::class);
        $storage->method('store')->willReturn('new.mp3');
        $storage->expects($this->once())->method('remove')->with('old.mp3');

        $item = $this->handler($storage)->handle(new ReplaceSongFileCommand(JukeboxIds::SONG, JukeboxIds::MODERATOR, false, $this->file));

        $this->assertSame('new.mp3', $item->fileName);
        $this->assertSame([180000, 1024], [$item->msDuration, $item->weight]);
        $this->assertSame('Get Wild', $item->title);
        $this->assertSame(7, $item->listenCount);
        $this->assertSame([SongFileReplacedEvent::class], $this->eventBus->publishedClasses());
    }

    public function testTheAdministratorReplacesAnyFile(): void
    {
        $this->storeSong(null);
        $storage = $this->createStub(SongAudioStorageInterface::class);
        $storage->method('store')->willReturn('new.mp3');

        $item = $this->handler($storage)->handle(new ReplaceSongFileCommand(JukeboxIds::SONG, null, true, $this->file));

        $this->assertSame('new.mp3', $item->fileName);
    }

    public function testAnotherModeratorIsDeniedAndTheNewFileIsRemoved(): void
    {
        $this->storeSong();
        $storage = $this->createMock(SongAudioStorageInterface::class);
        $storage->method('store')->willReturn('new.mp3');
        $storage->expects($this->once())->method('remove')->with('new.mp3');

        $this->expectException(JukeboxSongEditDeniedException::class);

        $this->handler($storage)->handle(new ReplaceSongFileCommand(JukeboxIds::SONG, JukeboxIds::OTHER_MODERATOR, false, $this->file));
    }

    public function testAnUnknownSongRemovesTheNewFile(): void
    {
        $storage = $this->createMock(SongAudioStorageInterface::class);
        $storage->method('store')->willReturn('new.mp3');
        $storage->expects($this->once())->method('remove')->with('new.mp3');

        $this->expectException(SongNotFoundException::class);

        $this->handler($storage)->handle(new ReplaceSongFileCommand(JukeboxIds::SONG, JukeboxIds::MODERATOR, false, $this->file));
    }

    private function handler(SongAudioStorageInterface $storage): ReplaceSongFileCommandHandler
    {
        $reader = $this->createStub(SongAudioReaderInterface::class);
        $reader->method('read')->willReturn(['msDuration' => 180000, 'title' => 'Tagged title']);

        return new ReplaceSongFileCommandHandler($this->songs, $reader, $storage, $this->clock(), $this->transactional(), $this->eventBus);
    }
}
