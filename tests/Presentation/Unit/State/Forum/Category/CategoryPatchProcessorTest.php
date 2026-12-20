<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Forum\Category;

use ApiPlatform\Metadata\Operation;
use App\Application\Forum\ReadModel\CategoryItem;
use App\Application\Forum\UseCase\Command\UpdateCategory\UpdateCategoryCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\Forum\Dto\Category\CategoryPatchInput;
use App\Presentation\Forum\State\Category\CategoryPatchProcessor;
use App\Presentation\Shared\State\PresentationErrorCode;
use App\Tests\Presentation\Unit\State\Forum\ForumStateTestTrait;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use stdClass;

final class CategoryPatchProcessorTest extends TestCase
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

    /**
     * `null` envoyé retire la description et remonte à la racine ; un champ absent ne change rien.
     */
    public function testProcessTellsASentNullFromAnAbsentField(): void
    {
        $input = new CategoryPatchInput();
        $input->name = 'Hardware';
        $input->position = 3;
        $input->setDescription(null);

        $this->commandBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($command): CategoryItem {
                $this->assertInstanceOf(UpdateCategoryCommand::class, $command);
                $this->assertSame(self::CHILD_ID, $command->categoryId);
                $this->assertSame('Hardware', $command->name);
                $this->assertTrue($command->changeDescription);
                $this->assertNull($command->description);
                $this->assertFalse($command->changeParent);
                $this->assertSame(3, $command->position);

                return $this->createCategoryItem();
            });

        new CategoryPatchProcessor($this->commandBus, $this->presenter())->process($input, $this->operation, ['id' => self::CHILD_ID]);
    }

    public function testProcessMovesUnderTheSentParent(): void
    {
        $input = new CategoryPatchInput();
        $input->setParentId(self::CATEGORY_ID);

        $this->commandBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($command): CategoryItem {
                $this->assertInstanceOf(UpdateCategoryCommand::class, $command);
                $this->assertTrue($command->changeParent);
                $this->assertSame(self::CATEGORY_ID, $command->parentId);
                $this->assertFalse($command->changeDescription);

                return $this->createCategoryItem();
            });

        new CategoryPatchProcessor($this->commandBus, $this->presenter())->process($input, $this->operation, ['id' => self::CHILD_ID]);
    }

    public function testProcessThrowsOnUnexpectedData(): void
    {
        $this->commandBus->expects($this->never())->method('dispatch');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(PresentationErrorCode::INVALID_INPUT->value);

        new CategoryPatchProcessor($this->commandBus, $this->presenter())->process(new stdClass(), $this->operation, ['id' => self::CHILD_ID]);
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

        new CategoryPatchProcessor($this->commandBus, $this->presenter())->process(new CategoryPatchInput(), $this->operation, $uriVariables);
    }
}
