<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Jukebox\Song;

use App\Application\Jukebox\UseCase\Command\DeleteSong\DeleteSongCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\Jukebox\State\Song\SongDeleteProcessor;
use App\Tests\Presentation\Unit\State\Jukebox\JukeboxStateTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SongDeleteProcessorTest extends TestCase
{
    use JukeboxStateTestTrait;

    public function testProcessPassesTheEditor(): void
    {
        $commandBus = $this->createMock(CommandBusInterface::class);
        $commandBus->expects($this->once())->method('dispatch')->with(new DeleteSongCommand(self::SONG_ID, self::USER_ID, false));

        new SongDeleteProcessor($commandBus, $this->reader(self::USER_ID))->process(null, $this->operation(), ['id' => self::SONG_ID]);
    }

    /**
     * @param array<string, mixed> $uriVariables
     */
    #[DataProvider('provideInvalidUriVariables')]
    public function testProcessRefusesAnInvalidId(array $uriVariables): void
    {
        $commandBus = $this->createMock(CommandBusInterface::class);
        $commandBus->expects($this->never())->method('dispatch');

        $this->assertInvalidInput(fn () => new SongDeleteProcessor($commandBus, $this->reader())->process(null, $this->operation(), $uriVariables));
    }
}
