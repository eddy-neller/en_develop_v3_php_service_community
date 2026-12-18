<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Gallery\Category;

use App\Application\Gallery\UseCase\Command\DeleteCategory\DeleteCategoryCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\Gallery\State\Category\CategoryDeleteProcessor;
use App\Tests\Presentation\Unit\State\Gallery\GalleryStateTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CategoryDeleteProcessorTest extends TestCase
{
    use GalleryStateTestTrait;

    public function testProcessDispatchesTheDeletion(): void
    {
        $commandBus = $this->createMock(CommandBusInterface::class);
        $commandBus->expects($this->once())->method('dispatch')->with(new DeleteCategoryCommand(self::CATEGORY_ID));

        new CategoryDeleteProcessor($commandBus)->process(null, $this->operation(), ['id' => self::CATEGORY_ID]);
    }

    /**
     * @param array<string, mixed> $uriVariables
     */
    #[DataProvider('provideInvalidUriVariables')]
    public function testProcessRefusesAnInvalidId(array $uriVariables): void
    {
        $commandBus = $this->createMock(CommandBusInterface::class);
        $commandBus->expects($this->never())->method('dispatch');

        $this->assertInvalidInput(fn () => new CategoryDeleteProcessor($commandBus)->process(null, $this->operation(), $uriVariables));
    }
}
