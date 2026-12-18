<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Gallery\Image;

use App\Application\Gallery\UseCase\Command\DeleteImage\DeleteImageCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\Gallery\State\Image\ImageDeleteProcessor;
use App\Tests\Presentation\Unit\State\Gallery\GalleryStateTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ImageDeleteProcessorTest extends TestCase
{
    use GalleryStateTestTrait;

    public function testProcessPassesTheEditor(): void
    {
        $commandBus = $this->createMock(CommandBusInterface::class);
        $commandBus->expects($this->once())->method('dispatch')->with(new DeleteImageCommand(self::IMAGE_ID, self::USER_ID, false));

        new ImageDeleteProcessor($commandBus, $this->reader(self::USER_ID))->process(null, $this->operation(), ['id' => self::IMAGE_ID]);
    }

    /**
     * @param array<string, mixed> $uriVariables
     */
    #[DataProvider('provideInvalidUriVariables')]
    public function testProcessRefusesAnInvalidId(array $uriVariables): void
    {
        $commandBus = $this->createMock(CommandBusInterface::class);
        $commandBus->expects($this->never())->method('dispatch');

        $this->assertInvalidInput(fn () => new ImageDeleteProcessor($commandBus, $this->reader())->process(null, $this->operation(), $uriVariables));
    }
}
