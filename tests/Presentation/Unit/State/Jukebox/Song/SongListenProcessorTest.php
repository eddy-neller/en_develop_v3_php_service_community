<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Jukebox\Song;

use App\Application\Jukebox\UseCase\Command\RecordSongListen\RecordSongListenCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\Jukebox\State\Song\SongListenProcessor;
use App\Tests\Presentation\Unit\State\Jukebox\JukeboxStateTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SongListenProcessorTest extends TestCase
{
    use JukeboxStateTestTrait;

    public function testProcessCountsAView(): void
    {
        $commandBus = $this->createMock(CommandBusInterface::class);
        $commandBus->expects($this->once())->method('dispatch')->with(new RecordSongListenCommand(self::SONG_ID));

        new SongListenProcessor($commandBus)->process(null, $this->operation(), ['id' => self::SONG_ID]);
    }

    /**
     * @param array<string, mixed> $uriVariables
     */
    #[DataProvider('provideInvalidUriVariables')]
    public function testProcessRefusesAnInvalidId(array $uriVariables): void
    {
        $commandBus = $this->createMock(CommandBusInterface::class);
        $commandBus->expects($this->never())->method('dispatch');

        $this->assertInvalidInput(fn () => new SongListenProcessor($commandBus)->process(null, $this->operation(), $uriVariables));
    }
}
