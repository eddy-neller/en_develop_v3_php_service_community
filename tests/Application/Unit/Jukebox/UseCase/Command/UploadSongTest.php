<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Jukebox\UseCase\Command;

use App\Application\Jukebox\Port\SongAudioReaderInterface;
use App\Application\Jukebox\Port\SongAudioStorageInterface;
use App\Application\Jukebox\UseCase\Command\UploadSong\UploadSongCommand;
use App\Application\Jukebox\UseCase\Command\UploadSong\UploadSongCommandHandler;
use App\Application\Shared\Port\FileInterface;
use App\Domain\Jukebox\Event\SongUploadedEvent;
use App\Domain\Jukebox\Exception\CategoryNotFoundException;
use App\Domain\Jukebox\Exception\InvalidJukeboxSongException;
use App\Domain\Jukebox\Exception\InvalidSongTitleException;
use App\Tests\Application\Unit\Jukebox\JukeboxIds;
use App\Tests\Application\Unit\Jukebox\JukeboxTestTrait;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

final class UploadSongTest extends TestCase
{
    use JukeboxTestTrait;

    private SongAudioReaderInterface&Stub $reader;

    private FileInterface&Stub $file;

    protected function setUp(): void
    {
        $this->setUpJukebox();
        $this->reader = $this->createStub(SongAudioReaderInterface::class);
        $this->reader->method('read')->willReturn(['msDuration' => 267960, 'title' => null]);
        $this->file = $this->createStub(FileInterface::class);
        $this->file->method('getSize')->willReturn(4738643);
    }

    public function testHandleStoresTheFileAndRecordsTheSong(): void
    {
        $storage = $this->createMock(SongAudioStorageInterface::class);
        $storage->expects($this->once())->method('store')->with($this->file)->willReturn('new.mp3');
        $storage->expects($this->never())->method('remove');

        $item = $this->handler($storage)->handle(new UploadSongCommand(JukeboxIds::MODERATOR, JukeboxIds::HEAVY, $this->file, 'Without You'));

        $this->assertSame($this->songs->nextId, $item->id);
        $this->assertSame(JukeboxIds::HEAVY, $item->categoryId);
        $this->assertSame(JukeboxIds::MODERATOR, $item->ownerId);
        $this->assertSame('Without You', $item->title);
        $this->assertSame('new.mp3', $item->fileName);
        $this->assertSame([267960, 4738643, 0], [$item->msDuration, $item->weight, $item->listenCount]);
        $this->assertArrayHasKey($item->id, $this->songs->songs);
        $this->assertSame([SongUploadedEvent::class], $this->eventBus->publishedClasses());
    }

    /**
     * @return iterable<string, array{string|null, string|null, string|null, string}>
     */
    public static function titleSources(): iterable
    {
        yield 'the given title first' => ['Given', 'Tagged', 'file.mp3', 'Given'];
        yield 'then the tags' => [null, 'TM Network - Get Wild', 'file.mp3', 'TM Network - Get Wild'];
        yield 'then the file name' => [null, null, 'City Hunter - Without You.mp3', 'City Hunter - Without You'];
    }

    #[DataProvider('titleSources')]
    public function testTheTitleComesFromTheCommandThenTheTagsThenTheFileName(?string $title, ?string $tagTitle, ?string $fileName, string $expected): void
    {
        $this->reader = $this->createStub(SongAudioReaderInterface::class);
        $this->reader->method('read')->willReturn(['msDuration' => 1000, 'title' => $tagTitle]);
        $storage = $this->createStub(SongAudioStorageInterface::class);
        $storage->method('store')->willReturn('new.mp3');

        $item = $this->handler($storage)->handle(new UploadSongCommand(JukeboxIds::MODERATOR, JukeboxIds::HEAVY, $this->file, $title, $fileName));

        $this->assertSame($expected, $item->title);
    }

    public function testASongWithoutAnyTitleIsRefusedBeforeStoringIt(): void
    {
        $storage = $this->createMock(SongAudioStorageInterface::class);
        $storage->expects($this->never())->method('store');

        $this->expectException(InvalidSongTitleException::class);

        $this->handler($storage)->handle(new UploadSongCommand(JukeboxIds::MODERATOR, JukeboxIds::HEAVY, $this->file));
    }

    public function testHandleRemovesTheStoredFileWhenTheCategoryIsUnknown(): void
    {
        $storage = $this->createMock(SongAudioStorageInterface::class);
        $storage->method('store')->willReturn('new.mp3');
        $storage->expects($this->once())->method('remove')->with('new.mp3');

        $this->expectException(CategoryNotFoundException::class);
        $this->expectExceptionMessage('The category does not exist.');

        $this->handler($storage)->handle(new UploadSongCommand(JukeboxIds::MODERATOR, JukeboxIds::UNKNOWN, $this->file, 'Without You'));
    }

    public function testHandleRejectsAnInvalidFileBeforeStoringIt(): void
    {
        $this->reader = $this->createStub(SongAudioReaderInterface::class);
        $this->reader->method('read')->willThrowException(InvalidJukeboxSongException::notMp3());
        $storage = $this->createMock(SongAudioStorageInterface::class);
        $storage->expects($this->never())->method('store');

        $this->expectException(InvalidJukeboxSongException::class);

        $this->handler($storage)->handle(new UploadSongCommand(JukeboxIds::MODERATOR, JukeboxIds::HEAVY, $this->file, 'Without You'));
    }

    public function testHandleNeedsAnOwner(): void
    {
        $storage = $this->createMock(SongAudioStorageInterface::class);
        $storage->expects($this->never())->method('store');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('A song needs an owner.');

        $this->handler($storage)->handle(new UploadSongCommand(null, JukeboxIds::HEAVY, $this->file, 'Without You'));
    }

    private function handler(SongAudioStorageInterface $storage): UploadSongCommandHandler
    {
        return new UploadSongCommandHandler(
            $this->songs,
            $this->categories,
            $this->reader,
            $storage,
            $this->clock(),
            $this->transactional(),
            $this->eventBus,
        );
    }
}
