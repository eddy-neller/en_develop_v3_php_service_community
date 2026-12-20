<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Forum\Category;

use ApiPlatform\Metadata\Operation;
use App\Application\Forum\UseCase\Command\DeleteCategory\DeleteCategoryCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\Forum\State\Category\CategoryDeleteProcessor;
use App\Presentation\Shared\State\PresentationErrorCode;
use App\Tests\Presentation\Unit\State\Forum\ForumStateTestTrait;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class CategoryDeleteProcessorTest extends TestCase
{
    use ForumStateTestTrait;

    private CommandBusInterface&MockObject $commandBus;

    private Operation&MockObject $operation;

    protected function setUp(): void
    {
        $this->commandBus = $this->createMock(CommandBusInterface::class);
        $this->operation = $this->createMock(Operation::class);
        $this->operation->expects($this->never())->method('getName');
    }

    public function testProcessDispatchesTheCategory(): void
    {
        $this->commandBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($command): null {
                $this->assertInstanceOf(DeleteCategoryCommand::class, $command);
                $this->assertSame(self::CATEGORY_ID, $command->categoryId);

                return null;
            });

        new CategoryDeleteProcessor($this->commandBus)->process(null, $this->operation, ['id' => self::CATEGORY_ID]);
    }

    /**
     * @param array<string, mixed> $uriVariables
     */
    #[DataProvider('provideInvalidUriVariables')]
    public function testProcessThrowsOnInvalidId(array $uriVariables): void
    {
        $this->commandBus->expects($this->never())->method('dispatch');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(PresentationErrorCode::INVALID_INPUT->value);

        new CategoryDeleteProcessor($this->commandBus)->process(null, $this->operation, $uriVariables);
    }
}
