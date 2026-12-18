<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Survey\UseCase\Command;

use App\Application\Survey\Port\QuestionRepositoryInterface;
use App\Application\Survey\UseCase\Command\RecordSurveyVote\RecordSurveyVoteCommand;
use App\Application\Survey\UseCase\Command\RecordSurveyVote\RecordSurveyVoteCommandHandler;
use App\Domain\Survey\Exception\AnswerNotFoundException;
use App\Domain\Survey\ValueObject\AnswerId;
use PHPUnit\Framework\TestCase;

final class RecordSurveyVoteTest extends TestCase
{
    private const string ANSWER_ID = '550e8400-e29b-41d4-a716-4466554400a1';

    public function testHandleCountsTheVote(): void
    {
        $repository = $this->createMock(QuestionRepositoryInterface::class);
        $repository->expects($this->once())
            ->method('incrementVoteCount')
            ->with($this->callback(static fn (AnswerId $id): bool => self::ANSWER_ID === $id->toString()))
            ->willReturn(true);
        $repository->expects($this->never())->method('findById');

        new RecordSurveyVoteCommandHandler($repository)->handle(new RecordSurveyVoteCommand(self::ANSWER_ID));
    }

    public function testHandleThrowsWhenNoPublishedQuestionHasThisAnswer(): void
    {
        $repository = $this->createStub(QuestionRepositoryInterface::class);
        $repository->method('incrementVoteCount')->willReturn(false);

        $this->expectException(AnswerNotFoundException::class);
        $this->expectExceptionMessage('Survey answer not found.');

        new RecordSurveyVoteCommandHandler($repository)->handle(new RecordSurveyVoteCommand(self::ANSWER_ID));
    }
}
