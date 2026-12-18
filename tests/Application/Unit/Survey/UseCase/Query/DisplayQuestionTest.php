<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Survey\UseCase\Query;

use App\Application\Survey\Port\QuestionRepositoryInterface;
use App\Application\Survey\UseCase\Query\DisplayQuestion\DisplayQuestionQuery;
use App\Application\Survey\UseCase\Query\DisplayQuestion\DisplayQuestionQueryHandler;
use App\Domain\Survey\Exception\QuestionNotFoundException;
use App\Domain\Survey\ValueObject\QuestionId;
use App\Tests\Application\Unit\Survey\QuestionFactoryTrait;
use PHPUnit\Framework\TestCase;

final class DisplayQuestionTest extends TestCase
{
    use QuestionFactoryTrait;

    public function testHandleReturnsThePublishedQuestionWithItsAnswersAndVotes(): void
    {
        $repository = $this->createMock(QuestionRepositoryInterface::class);
        $repository->expects($this->once())
            ->method('findById')
            ->with($this->callback(static fn (QuestionId $id): bool => self::QUESTION_ID === $id->toString()))
            ->willReturn($this->createQuestion());

        $item = new DisplayQuestionQueryHandler($repository)->handle(new DisplayQuestionQuery(self::QUESTION_ID));

        $this->assertSame(self::QUESTION_ID, $item->id);
        $this->assertSame('Votre langage préféré ?', $item->title);
        $this->assertSame(7, $item->voteCount);
        $this->assertSame(
            [[self::ANSWER_A, 'PHP', 0, 3], [self::ANSWER_B, 'Python', 1, 4]],
            array_map(static fn ($answer): array => [$answer->id, $answer->title, $answer->position, $answer->voteCount], $item->answers),
        );
    }

    public function testHandleHidesAnUnpublishedQuestionFromVisitors(): void
    {
        $repository = $this->createStub(QuestionRepositoryInterface::class);
        $repository->method('findById')->willReturn($this->createQuestion(published: false));

        $this->expectException(QuestionNotFoundException::class);

        new DisplayQuestionQueryHandler($repository)->handle(new DisplayQuestionQuery(self::QUESTION_ID));
    }

    public function testHandleShowsAnUnpublishedQuestionToTheAdministrator(): void
    {
        $repository = $this->createStub(QuestionRepositoryInterface::class);
        $repository->method('findById')->willReturn($this->createQuestion(published: false));

        $item = new DisplayQuestionQueryHandler($repository)->handle(new DisplayQuestionQuery(self::QUESTION_ID, includeUnpublished: true));

        $this->assertFalse($item->published);
    }

    public function testHandleThrowsForAnUnknownQuestion(): void
    {
        $repository = $this->createStub(QuestionRepositoryInterface::class);
        $repository->method('findById')->willReturn(null);

        $this->expectException(QuestionNotFoundException::class);

        new DisplayQuestionQueryHandler($repository)->handle(new DisplayQuestionQuery(self::QUESTION_ID, includeUnpublished: true));
    }
}
