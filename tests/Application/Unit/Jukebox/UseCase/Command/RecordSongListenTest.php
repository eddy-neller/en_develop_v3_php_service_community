<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Jukebox\UseCase\Command;

use App\Application\Jukebox\UseCase\Command\RecordSongListen\RecordSongListenCommand;
use App\Application\Jukebox\UseCase\Command\RecordSongListen\RecordSongListenCommandHandler;
use App\Domain\Jukebox\Exception\SongNotFoundException;
use App\Tests\Application\Unit\Jukebox\JukeboxIds;
use App\Tests\Application\Unit\Jukebox\JukeboxTestTrait;
use PHPUnit\Framework\TestCase;

final class RecordSongListenTest extends TestCase
{
    use JukeboxTestTrait;

    protected function setUp(): void
    {
        $this->setUpJukebox();
    }

    public function testAListenToAKnownSongIsRecordedWithoutAnyEvent(): void
    {
        $this->storeSong();

        new RecordSongListenCommandHandler($this->songs)->handle(new RecordSongListenCommand(JukeboxIds::SONG));

        $this->assertSame([], $this->eventBus->published);
    }

    public function testAListenToAnUnknownSongIsRefused(): void
    {
        $this->expectException(SongNotFoundException::class);

        new RecordSongListenCommandHandler($this->songs)->handle(new RecordSongListenCommand(JukeboxIds::SONG));
    }
}
