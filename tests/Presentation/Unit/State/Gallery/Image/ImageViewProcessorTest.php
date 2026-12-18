<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Gallery\Image;

use App\Application\Gallery\UseCase\Command\RecordImageView\RecordImageViewCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\Gallery\State\Image\ImageViewProcessor;
use App\Tests\Presentation\Unit\State\Gallery\GalleryStateTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ImageViewProcessorTest extends TestCase
{
    use GalleryStateTestTrait;

    public function testProcessCountsAView(): void
    {
        $commandBus = $this->createMock(CommandBusInterface::class);
        $commandBus->expects($this->once())->method('dispatch')->with(new RecordImageViewCommand(self::IMAGE_ID));

        new ImageViewProcessor($commandBus)->process(null, $this->operation(), ['id' => self::IMAGE_ID]);
    }

    /**
     * @param array<string, mixed> $uriVariables
     */
    #[DataProvider('provideInvalidUriVariables')]
    public function testProcessRefusesAnInvalidId(array $uriVariables): void
    {
        $commandBus = $this->createMock(CommandBusInterface::class);
        $commandBus->expects($this->never())->method('dispatch');

        $this->assertInvalidInput(fn () => new ImageViewProcessor($commandBus)->process(null, $this->operation(), $uriVariables));
    }
}
