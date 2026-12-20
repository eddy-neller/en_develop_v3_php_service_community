<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Forum\Topic;

use ApiPlatform\Metadata\Operation;
use App\Application\Forum\ReadModel\TopicItem;
use App\Application\Forum\UseCase\Command\MoveTopic\MoveTopicCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\Forum\Dto\Topic\TopicMoveInput;
use App\Presentation\Forum\State\Topic\TopicMoveProcessor;
use App\Presentation\Shared\State\PresentationErrorCode;
use App\Tests\Presentation\Unit\State\Forum\ForumStateTestTrait;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use stdClass;

final class TopicMoveProcessorTest extends TestCase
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

    public function testProcessDispatchesTheTopicAndItsNewCategory(): void
    {
        $this->commandBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($command): TopicItem {
                $this->assertInstanceOf(MoveTopicCommand::class, $command);
                $this->assertSame(self::TOPIC_ID, $command->topicId);
                $this->assertSame(self::CATEGORY_ID, $command->categoryId);

                return $this->createTopicItem();
            });

        $topic = new TopicMoveProcessor($this->commandBus, $this->presenter())->process($this->createInput(), $this->operation, ['id' => self::TOPIC_ID]);

        $this->assertSame(self::TOPIC_ID, $topic->id);
    }

    public function testProcessThrowsOnUnexpectedData(): void
    {
        $this->commandBus->expects($this->never())->method('dispatch');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(PresentationErrorCode::INVALID_INPUT->value);

        new TopicMoveProcessor($this->commandBus, $this->presenter())->process(new stdClass(), $this->operation, ['id' => self::TOPIC_ID]);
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

        new TopicMoveProcessor($this->commandBus, $this->presenter())->process($this->createInput(), $this->operation, $uriVariables);
    }

    private function createInput(): TopicMoveInput
    {
        $input = new TopicMoveInput();
        $input->categoryId = self::CATEGORY_ID;

        return $input;
    }
}
