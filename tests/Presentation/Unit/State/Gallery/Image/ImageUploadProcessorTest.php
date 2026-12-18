<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Gallery\Image;

use App\Application\Gallery\UseCase\Command\UploadImage\UploadImageCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\Gallery\Dto\Image\ImageUploadInput;
use App\Presentation\Gallery\State\Image\ImageUploadProcessor;
use App\Tests\Presentation\Unit\State\Gallery\GalleryStateTestTrait;
use PHPUnit\Framework\TestCase;
use stdClass;

final class ImageUploadProcessorTest extends TestCase
{
    use GalleryStateTestTrait;

    public function testProcessMakesTheCallerTheAuthor(): void
    {
        $input = new ImageUploadInput();
        $input->imageFile = $this->uploadedFile();
        $input->categoryId = self::CATEGORY_ID;

        $commandBus = $this->createMock(CommandBusInterface::class);
        $commandBus->expects($this->once())->method('dispatch')
            ->willReturnCallback(function (object $command) {
                $this->assertInstanceOf(UploadImageCommand::class, $command);
                $this->assertSame(self::USER_ID, $command->ownerId);
                $this->assertSame(self::CATEGORY_ID, $command->categoryId);

                return $this->imageItem();
            });

        $resource = new ImageUploadProcessor($commandBus, $this->presenter(), $this->reader(self::USER_ID))->process($input, $this->operation());

        $this->assertSame(self::IMAGE_ID, $resource->id);
    }

    /**
     * Fichier ou catégorie manquant : la validation l'a déjà refusé, ce garde-fou ne sert qu'à typer.
     */
    public function testProcessRefusesAnIncompleteInput(): void
    {
        $commandBus = $this->createMock(CommandBusInterface::class);
        $commandBus->expects($this->never())->method('dispatch');
        $processor = new ImageUploadProcessor($commandBus, $this->presenter(), $this->reader(self::USER_ID));
        $withoutCategory = new ImageUploadInput();
        $withoutCategory->imageFile = $this->uploadedFile();

        $withoutFile = new ImageUploadInput();
        $withoutFile->categoryId = self::CATEGORY_ID;

        $this->assertInvalidInput(fn () => $processor->process(new stdClass(), $this->operation()));
        $this->assertInvalidInput(fn () => $processor->process($withoutCategory, $this->operation()));
        $this->assertInvalidInput(fn () => $processor->process($withoutFile, $this->operation()));
    }
}
