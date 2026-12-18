<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Gallery\Image;

use App\Application\Gallery\UseCase\Command\ReplaceImageFile\ReplaceImageFileCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\Gallery\Dto\Image\ImageFileInput;
use App\Presentation\Gallery\State\Image\ImageFileProcessor;
use App\Tests\Presentation\Unit\State\Gallery\GalleryStateTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;

final class ImageFileProcessorTest extends TestCase
{
    use GalleryStateTestTrait;

    public function testProcessPassesTheEditor(): void
    {
        $input = new ImageFileInput();
        $input->imageFile = $this->uploadedFile();

        $commandBus = $this->createMock(CommandBusInterface::class);
        $commandBus->expects($this->once())->method('dispatch')
            ->willReturnCallback(function (object $command) {
                $this->assertInstanceOf(ReplaceImageFileCommand::class, $command);
                $this->assertSame([self::IMAGE_ID, self::USER_ID, true], [$command->imageId, $command->editorId, $command->isAdministrator]);

                return $this->imageItem();
            });

        new ImageFileProcessor($commandBus, $this->presenter(), $this->reader(self::USER_ID, true))->process($input, $this->operation(), ['id' => self::IMAGE_ID]);
    }

    public function testProcessRefusesAnInputWithoutFile(): void
    {
        $commandBus = $this->createMock(CommandBusInterface::class);
        $commandBus->expects($this->never())->method('dispatch');
        $processor = new ImageFileProcessor($commandBus, $this->presenter(), $this->reader());

        $this->assertInvalidInput(fn () => $processor->process(new stdClass(), $this->operation(), ['id' => self::IMAGE_ID]));
        $this->assertInvalidInput(fn () => $processor->process(new ImageFileInput(), $this->operation(), ['id' => self::IMAGE_ID]));
    }

    /**
     * @param array<string, mixed> $uriVariables
     */
    #[DataProvider('provideInvalidUriVariables')]
    public function testProcessRefusesAnInvalidId(array $uriVariables): void
    {
        $commandBus = $this->createMock(CommandBusInterface::class);
        $commandBus->expects($this->never())->method('dispatch');
        $input = new ImageFileInput();
        $input->imageFile = $this->uploadedFile();

        $this->assertInvalidInput(fn () => new ImageFileProcessor($commandBus, $this->presenter(), $this->reader())->process($input, $this->operation(), $uriVariables));
    }
}
