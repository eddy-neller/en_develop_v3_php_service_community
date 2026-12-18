<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Jukebox\UseCase\Command;

use App\Application\Jukebox\UseCase\Command\ForgetJukeboxSongOwner\ForgetJukeboxSongOwnerCommand;
use App\Application\Jukebox\UseCase\Command\ForgetJukeboxSongOwner\ForgetJukeboxSongOwnerCommandHandler;
use App\Domain\Jukebox\Event\SongOwnerForgottenEvent;
use App\Tests\Application\Unit\Jukebox\JukeboxIds;
use App\Tests\Application\Unit\Jukebox\JukeboxTestTrait;
use PHPUnit\Framework\TestCase;

final class ForgetJukeboxSongOwnerTest extends TestCase
{
    use JukeboxTestTrait;

    protected function setUp(): void
    {
        $this->setUpJukebox();
    }

    public function testTheSongsStayWithoutOwnerAndAReplayChangesNothing(): void
    {
        $song = $this->storeSong();
        $handler = new ForgetJukeboxSongOwnerCommandHandler($this->songs, $this->clock(), $this->transactional(), $this->eventBus);

        $handler->handle(new ForgetJukeboxSongOwnerCommand(JukeboxIds::MODERATOR));
        $handler->handle(new ForgetJukeboxSongOwnerCommand(JukeboxIds::MODERATOR));

        $this->assertNull($song->getOwnerId());
        $this->assertArrayHasKey(JukeboxIds::SONG, $this->songs->songs);
        $this->assertSame([SongOwnerForgottenEvent::class], $this->eventBus->publishedClasses());
    }
}
