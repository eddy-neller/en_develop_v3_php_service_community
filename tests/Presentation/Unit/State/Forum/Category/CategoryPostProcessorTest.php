<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Forum\Category;

use ApiPlatform\Metadata\Operation;
use App\Application\Forum\ReadModel\CategoryItem;
use App\Application\Forum\UseCase\Command\CreateCategory\CreateCategoryCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\Forum\Dto\Category\CategoryPostInput;
use App\Presentation\Forum\State\Category\CategoryPostProcessor;
use App\Presentation\Shared\State\PresentationErrorCode;
use App\Tests\Presentation\Unit\State\Forum\ForumStateTestTrait;
use LogicException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use stdClass;

final class CategoryPostProcessorTest extends TestCase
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

    public function testProcessDispatchesTheInput(): void
    {
        $input = new CategoryPostInput();
        $input->name = 'PC';
        $input->description = 'Desktops.';
        $input->parentId = self::CATEGORY_ID;
        $input->position = 2;

        $this->commandBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($command): CategoryItem {
                $this->assertInstanceOf(CreateCategoryCommand::class, $command);
                $this->assertSame('PC', $command->name);
                $this->assertSame('Desktops.', $command->description);
                $this->assertSame(self::CATEGORY_ID, $command->parentId);
                $this->assertSame(2, $command->position);

                return $this->createCategoryItem();
            });

        $resource = new CategoryPostProcessor($this->commandBus, $this->presenter())->process($input, $this->operation);

        $this->assertSame(self::CATEGORY_ID, $resource->id);
    }

    public function testProcessThrowsOnUnexpectedData(): void
    {
        $this->commandBus->expects($this->never())->method('dispatch');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(PresentationErrorCode::INVALID_INPUT->value);

        new CategoryPostProcessor($this->commandBus, $this->presenter())->process(new stdClass(), $this->operation);
    }
}
