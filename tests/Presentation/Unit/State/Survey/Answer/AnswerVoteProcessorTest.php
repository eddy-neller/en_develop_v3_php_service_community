<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Survey\Answer;

use ApiPlatform\Metadata\Operation;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Application\Survey\UseCase\Command\RecordSurveyVote\RecordSurveyVoteCommand;
use App\Presentation\Survey\State\Answer\AnswerVoteProcessor;
use LogicException;
use PHPUnit\Framework\TestCase;

final class AnswerVoteProcessorTest extends TestCase
{
    private const string ANSWER_ID = '550e8400-e29b-41d4-a716-4466554400a1';

    public function testProcessDispatchesTheVote(): void
    {
        $commandBus = $this->createMock(CommandBusInterface::class);
        $commandBus->expects($this->once())
            ->method('dispatch')
            ->with($this->callback(static fn ($command): bool => $command instanceof RecordSurveyVoteCommand && self::ANSWER_ID === $command->answerId));

        new AnswerVoteProcessor($commandBus)->process(null, $this->createStub(Operation::class), ['id' => self::ANSWER_ID]);
    }

    public function testProcessRejectsAMissingId(): void
    {
        $commandBus = $this->createMock(CommandBusInterface::class);
        $commandBus->expects($this->never())->method('dispatch');

        $this->expectException(LogicException::class);

        new AnswerVoteProcessor($commandBus)->process(null, $this->createStub(Operation::class), []);
    }
}
