<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Jukebox\Song;

use App\Application\Jukebox\UseCase\Command\ReplaceSongFile\ReplaceSongFileCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\Jukebox\Dto\Song\SongFileInput;
use App\Presentation\Jukebox\State\Song\SongFileProcessor;
use App\Tests\Presentation\Unit\State\Jukebox\JukeboxStateTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;

final class SongFileProcessorTest extends TestCase
{
    use JukeboxStateTestTrait;

    public function testProcessPassesTheEditor(): void
    {
        $input = new SongFileInput();
        $input->songFile = $this->uploadedFile();

        $commandBus = $this->createMock(CommandBusInterface::class);
        $commandBus->expects($this->once())->method('dispatch')
            ->willReturnCallback(function (object $command) {
                $this->assertInstanceOf(ReplaceSongFileCommand::class, $command);
                $this->assertSame([self::SONG_ID, self::USER_ID, true], [$command->songId, $command->editorId, $command->isAdministrator]);

                return $this->songItem();
            });

        new SongFileProcessor($commandBus, $this->presenter(), $this->reader(self::USER_ID, true))->process($input, $this->operation(), ['id' => self::SONG_ID]);
    }

    public function testProcessRefusesAnInputWithoutFile(): void
    {
        $commandBus = $this->createMock(CommandBusInterface::class);
        $commandBus->expects($this->never())->method('dispatch');
        $processor = new SongFileProcessor($commandBus, $this->presenter(), $this->reader());

        $this->assertInvalidInput(fn () => $processor->process(new stdClass(), $this->operation(), ['id' => self::SONG_ID]));
        $this->assertInvalidInput(fn () => $processor->process(new SongFileInput(), $this->operation(), ['id' => self::SONG_ID]));
    }

    /**
     * @param array<string, mixed> $uriVariables
     */
    #[DataProvider('provideInvalidUriVariables')]
    public function testProcessRefusesAnInvalidId(array $uriVariables): void
    {
        $commandBus = $this->createMock(CommandBusInterface::class);
        $commandBus->expects($this->never())->method('dispatch');
        $input = new SongFileInput();
        $input->songFile = $this->uploadedFile();

        $this->assertInvalidInput(fn () => new SongFileProcessor($commandBus, $this->presenter(), $this->reader())->process($input, $this->operation(), $uriVariables));
    }
}
