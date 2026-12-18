<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Survey\Question;

use ApiPlatform\Metadata\Operation;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Application\Survey\UseCase\Command\DeleteQuestion\DeleteQuestionCommand;
use App\Presentation\Survey\State\Question\QuestionDeleteProcessor;
use LogicException;
use PHPUnit\Framework\TestCase;

final class QuestionDeleteProcessorTest extends TestCase
{
    private const string QUESTION_ID = '550e8400-e29b-41d4-a716-446655440000';

    public function testProcessDispatchesTheDeletion(): void
    {
        $commandBus = $this->createMock(CommandBusInterface::class);
        $commandBus->expects($this->once())
            ->method('dispatch')
            ->with($this->callback(static fn ($command): bool => $command instanceof DeleteQuestionCommand && self::QUESTION_ID === $command->questionId));

        new QuestionDeleteProcessor($commandBus)->process(null, $this->createStub(Operation::class), ['id' => self::QUESTION_ID]);
    }

    public function testProcessRejectsAMissingId(): void
    {
        $commandBus = $this->createMock(CommandBusInterface::class);
        $commandBus->expects($this->never())->method('dispatch');

        $this->expectException(LogicException::class);

        new QuestionDeleteProcessor($commandBus)->process(null, $this->createStub(Operation::class), ['id' => '']);
    }
}
