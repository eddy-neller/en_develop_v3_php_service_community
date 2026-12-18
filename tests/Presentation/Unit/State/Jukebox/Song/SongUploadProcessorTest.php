<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Jukebox\Song;

use App\Application\Jukebox\UseCase\Command\UploadSong\UploadSongCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\Jukebox\Dto\Song\SongUploadInput;
use App\Presentation\Jukebox\State\Song\SongUploadProcessor;
use App\Tests\Presentation\Unit\State\Jukebox\JukeboxStateTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;

final class SongUploadProcessorTest extends TestCase
{
    use JukeboxStateTestTrait;

    /**
     * @return iterable<string, array{string|null, string|null}>
     */
    public static function provideTitles(): iterable
    {
        yield 'given' => ['Get Wild', 'Get Wild'];
        yield 'absent' => [null, null];
        // Un champ de formulaire laissé vide : aux tags, puis au nom du fichier, de donner le titre.
        yield 'blank' => ['   ', null];
    }

    #[DataProvider('provideTitles')]
    public function testProcessMakesTheCallerTheAuthorAndPassesTheClientFileName(?string $title, ?string $expectedTitle): void
    {
        $input = new SongUploadInput();
        $input->songFile = $this->uploadedFile();
        $input->categoryId = self::CATEGORY_ID;
        $input->title = $title;

        $commandBus = $this->createMock(CommandBusInterface::class);
        $commandBus->expects($this->once())->method('dispatch')
            ->willReturnCallback(function (object $command) use ($expectedTitle) {
                $this->assertInstanceOf(UploadSongCommand::class, $command);
                $this->assertSame(self::USER_ID, $command->ownerId);
                $this->assertSame(self::CATEGORY_ID, $command->categoryId);
                $this->assertSame($expectedTitle, $command->title);
                $this->assertSame('Get Wild.mp3', $command->fileName);

                return $this->songItem();
            });

        $resource = new SongUploadProcessor($commandBus, $this->presenter(), $this->reader(self::USER_ID))->process($input, $this->operation());

        $this->assertSame(self::SONG_ID, $resource->id);
    }

    /**
     * Fichier ou catégorie manquant : la validation l'a déjà refusé, ce garde-fou ne sert qu'à typer.
     */
    public function testProcessRefusesAnIncompleteInput(): void
    {
        $commandBus = $this->createMock(CommandBusInterface::class);
        $commandBus->expects($this->never())->method('dispatch');
        $processor = new SongUploadProcessor($commandBus, $this->presenter(), $this->reader(self::USER_ID));
        $withoutCategory = new SongUploadInput();
        $withoutCategory->songFile = $this->uploadedFile();

        $withoutFile = new SongUploadInput();
        $withoutFile->categoryId = self::CATEGORY_ID;

        $this->assertInvalidInput(fn () => $processor->process(new stdClass(), $this->operation()));
        $this->assertInvalidInput(fn () => $processor->process($withoutCategory, $this->operation()));
        $this->assertInvalidInput(fn () => $processor->process($withoutFile, $this->operation()));
    }
}
