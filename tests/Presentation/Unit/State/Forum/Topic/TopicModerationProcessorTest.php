<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Forum\Topic;

use ApiPlatform\Metadata\Operation;
use App\Application\Forum\ReadModel\ModeratedTopics;
use App\Application\Forum\UseCase\Command\ModerateTopics\ModerateTopicsCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\Forum\Dto\Topic\TopicModerationInput;
use App\Presentation\Forum\State\Topic\TopicModerationProcessor;
use App\Presentation\Shared\State\PresentationErrorCode;
use App\Tests\Presentation\Unit\State\Forum\ForumStateTestTrait;
use LogicException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use stdClass;

final class TopicModerationProcessorTest extends TestCase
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

    public function testProcessDispatchesTheActionAndReturnsTheTopics(): void
    {
        $input = new TopicModerationInput();
        $input->action = 'pin';
        $input->topics = [self::TOPIC_ID];

        $this->commandBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($command): ModeratedTopics {
                $this->assertInstanceOf(ModerateTopicsCommand::class, $command);
                $this->assertSame('pin', $command->action);
                $this->assertSame([self::TOPIC_ID], $command->topicIds);

                return new ModeratedTopics(1, [$this->createTopicItem()]);
            });

        $output = new TopicModerationProcessor($this->commandBus, $this->presenter())->process($input, $this->operation);

        $this->assertSame(1, $output->count);
        $this->assertSame(self::TOPIC_ID, $output->topics[0]->id);
    }

    public function testProcessThrowsOnUnexpectedData(): void
    {
        $this->commandBus->expects($this->never())->method('dispatch');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(PresentationErrorCode::INVALID_INPUT->value);

        new TopicModerationProcessor($this->commandBus, $this->presenter())->process(new stdClass(), $this->operation);
    }
}
