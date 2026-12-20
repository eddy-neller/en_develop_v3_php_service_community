<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Forum\Topic;

use ApiPlatform\Metadata\Operation;
use App\Application\Forum\UseCase\Command\RecordTopicView\RecordTopicViewCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\Forum\State\Topic\TopicViewProcessor;
use App\Presentation\Shared\State\PresentationErrorCode;
use App\Tests\Presentation\Unit\State\Forum\ForumStateTestTrait;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class TopicViewProcessorTest extends TestCase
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

    public function testProcessDispatchesTheView(): void
    {
        $this->commandBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($command): null {
                $this->assertInstanceOf(RecordTopicViewCommand::class, $command);
                $this->assertSame(self::TOPIC_ID, $command->topicId);

                return null;
            });

        new TopicViewProcessor($this->commandBus)->process(null, $this->operation, ['id' => self::TOPIC_ID]);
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

        new TopicViewProcessor($this->commandBus)->process(null, $this->operation, $uriVariables);
    }
}
