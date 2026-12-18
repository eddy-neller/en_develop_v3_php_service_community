<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Jukebox\Song;

use App\Application\Jukebox\UseCase\Command\UpdateSong\UpdateSongCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\Jukebox\Dto\Song\SongPatchInput;
use App\Presentation\Jukebox\State\Song\SongPatchProcessor;
use App\Tests\Presentation\Unit\State\Jukebox\JukeboxStateTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;

final class SongPatchProcessorTest extends TestCase
{
    use JukeboxStateTestTrait;

    public function testProcessRenamesAndMovesTheSong(): void
    {
        $input = new SongPatchInput();
        $input->title = 'Get Wild';
        $input->categoryId = self::CATEGORY_ID;

        $commandBus = $this->createMock(CommandBusInterface::class);
        $commandBus->expects($this->once())->method('dispatch')
            ->with(new UpdateSongCommand(self::SONG_ID, self::USER_ID, false, 'Get Wild', self::CATEGORY_ID))
            ->willReturn($this->songItem());

        new SongPatchProcessor($commandBus, $this->presenter(), $this->reader(self::USER_ID))->process($input, $this->operation(), ['id' => self::SONG_ID]);
    }

    /**
     * Un champ absent ne change pas : le cas d'usage reçoit `null`.
     */
    public function testProcessPassesAnAbsentFieldAsUnchanged(): void
    {
        $input = new SongPatchInput();
        $input->title = 'Get Wild';

        $commandBus = $this->createMock(CommandBusInterface::class);
        $commandBus->expects($this->once())->method('dispatch')
            ->with(new UpdateSongCommand(self::SONG_ID, self::USER_ID, true, 'Get Wild'))
            ->willReturn($this->songItem());

        new SongPatchProcessor($commandBus, $this->presenter(), $this->reader(self::USER_ID, true))->process($input, $this->operation(), ['id' => self::SONG_ID]);
    }

    public function testProcessRefusesAnotherInput(): void
    {
        $commandBus = $this->createMock(CommandBusInterface::class);
        $commandBus->expects($this->never())->method('dispatch');

        $this->assertInvalidInput(fn () => new SongPatchProcessor($commandBus, $this->presenter(), $this->reader())->process(new stdClass(), $this->operation(), ['id' => self::SONG_ID]));
    }

    /**
     * @param array<string, mixed> $uriVariables
     */
    #[DataProvider('provideInvalidUriVariables')]
    public function testProcessRefusesAnInvalidId(array $uriVariables): void
    {
        $commandBus = $this->createMock(CommandBusInterface::class);
        $commandBus->expects($this->never())->method('dispatch');

        $this->assertInvalidInput(fn () => new SongPatchProcessor($commandBus, $this->presenter(), $this->reader())->process(new SongPatchInput(), $this->operation(), $uriVariables));
    }
}
