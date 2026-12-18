<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Gallery\Image;

use App\Application\Gallery\UseCase\Command\MoveImage\MoveImageCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\Gallery\Dto\Image\ImagePatchInput;
use App\Presentation\Gallery\State\Image\ImagePatchProcessor;
use App\Tests\Presentation\Unit\State\Gallery\GalleryStateTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;

final class ImagePatchProcessorTest extends TestCase
{
    use GalleryStateTestTrait;

    public function testProcessMovesTheImage(): void
    {
        $input = new ImagePatchInput();
        $input->categoryId = self::CATEGORY_ID;

        $commandBus = $this->createMock(CommandBusInterface::class);
        $commandBus->expects($this->once())->method('dispatch')
            ->with(new MoveImageCommand(self::IMAGE_ID, self::USER_ID, false, self::CATEGORY_ID))
            ->willReturn($this->imageItem());

        new ImagePatchProcessor($commandBus, $this->presenter(), $this->reader(self::USER_ID))->process($input, $this->operation(), ['id' => self::IMAGE_ID]);
    }

    public function testProcessRefusesAnInputWithoutCategory(): void
    {
        $commandBus = $this->createMock(CommandBusInterface::class);
        $commandBus->expects($this->never())->method('dispatch');
        $processor = new ImagePatchProcessor($commandBus, $this->presenter(), $this->reader());

        $this->assertInvalidInput(fn () => $processor->process(new stdClass(), $this->operation(), ['id' => self::IMAGE_ID]));
        $this->assertInvalidInput(fn () => $processor->process(new ImagePatchInput(), $this->operation(), ['id' => self::IMAGE_ID]));
    }

    /**
     * @param array<string, mixed> $uriVariables
     */
    #[DataProvider('provideInvalidUriVariables')]
    public function testProcessRefusesAnInvalidId(array $uriVariables): void
    {
        $commandBus = $this->createMock(CommandBusInterface::class);
        $commandBus->expects($this->never())->method('dispatch');
        $input = new ImagePatchInput();
        $input->categoryId = self::CATEGORY_ID;

        $this->assertInvalidInput(fn () => new ImagePatchProcessor($commandBus, $this->presenter(), $this->reader())->process($input, $this->operation(), $uriVariables));
    }
}
