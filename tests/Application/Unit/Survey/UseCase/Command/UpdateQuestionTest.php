<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Survey\UseCase\Command;

use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\SlugGeneratorInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Application\Survey\Port\QuestionRepositoryInterface;
use App\Application\Survey\UseCase\Command\UpdateQuestion\UpdateQuestionCommand;
use App\Application\Survey\UseCase\Command\UpdateQuestion\UpdateQuestionCommandHandler;
use App\Domain\SharedKernel\Exception\InvalidUuidException;
use App\Domain\SharedKernel\ValueObject\Slug;
use App\Domain\Survey\Event\QuestionPublishedEvent;
use App\Domain\Survey\Event\QuestionRevisedEvent;
use App\Domain\Survey\Event\QuestionUnpublishedEvent;
use App\Domain\Survey\Exception\QuestionNotFoundException;
use App\Domain\Survey\Exception\QuestionTitleAlreadyUsedException;
use App\Domain\Survey\Exception\SurveyAnswersFrozenException;
use App\Domain\Survey\ValueObject\AnswerId;
use App\Domain\Survey\ValueObject\QuestionId;
use App\Tests\Application\Unit\Survey\QuestionFactoryTrait;
use DateTimeImmutable;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

final class UpdateQuestionTest extends TestCase
{
    use QuestionFactoryTrait;

    private const string NEW_ANSWER = '550e8400-e29b-41d4-a716-4466554400c3';

    private QuestionRepositoryInterface&Stub $repository;

    private DomainEventBusInterface&Stub $eventBus;

    protected function setUp(): void
    {
        $this->repository = $this->createStub(QuestionRepositoryInterface::class);
        $this->eventBus = $this->createStub(DomainEventBusInterface::class);
    }

    public function testHandleRevisesTheTitleAndReplacesTheAnswers(): void
    {
        $now = new DateTimeImmutable('2026-12-18 10:00:00');
        $this->repository = $this->createMock(QuestionRepositoryInterface::class);
        $repository = $this->repository;
        $repository->method('findById')->willReturn($this->createQuestion(votesA: 0, votesB: 0));
        $repository->expects($this->once())->method('nextAnswerIdentity')->willReturn(AnswerId::fromString(self::NEW_ANSWER));
        $repository->expects($this->once())
            ->method('isTitleOrSlugTaken')
            ->with($this->anything(), $this->anything(), $this->callback(static fn (QuestionId $id): bool => self::QUESTION_ID === $id->toString()))
            ->willReturn(false);
        $repository->expects($this->once())->method('save');
        $this->eventBus = $this->createMock(DomainEventBusInterface::class);
        $eventBus = $this->eventBus;
        $eventBus->expects($this->once())
            ->method('publishAll')
            ->with($this->callback(static fn (array $events): bool => 1 === count($events) && $events[0] instanceof QuestionRevisedEvent));

        $item = $this->handler($now)->handle(new UpdateQuestionCommand(
            questionId: self::QUESTION_ID,
            title: 'Votre framework ?',
            answers: [['id' => self::ANSWER_B, 'title' => 'Symfony'], ['id' => null, 'title' => 'Laravel']],
        ));

        $this->assertSame('Votre framework ?', $item->title);
        $this->assertSame('votre-framework', $item->slug);
        $this->assertSame([self::ANSWER_B, self::NEW_ANSWER], array_map(static fn ($answer): string => $answer->id, $item->answers));
        $this->assertSame(['Symfony', 'Laravel'], array_map(static fn ($answer): string => $answer->title, $item->answers));
        $this->assertSame($now, $item->updatedAt);
    }

    public function testHandleOnlyPublishesWhenNothingElseIsGiven(): void
    {
        $this->repository = $this->createMock(QuestionRepositoryInterface::class);
        $repository = $this->repository;
        $repository->method('findById')->willReturn($this->createQuestion(published: false));
        $repository->expects($this->never())->method('isTitleOrSlugTaken');
        $repository->expects($this->never())->method('nextAnswerIdentity');
        $this->eventBus = $this->createMock(DomainEventBusInterface::class);
        $eventBus = $this->eventBus;
        $eventBus->expects($this->once())
            ->method('publishAll')
            ->with($this->callback(static fn (array $events): bool => 1 === count($events) && $events[0] instanceof QuestionPublishedEvent));

        $item = $this->handler()->handle(new UpdateQuestionCommand(questionId: self::QUESTION_ID, published: true));

        $this->assertTrue($item->published);
        $this->assertSame('Votre langage préféré ?', $item->title);
    }

    public function testHandleUnpublishes(): void
    {
        $this->repository->method('findById')->willReturn($this->createQuestion());
        $this->eventBus = $this->createMock(DomainEventBusInterface::class);
        $eventBus = $this->eventBus;
        $eventBus->expects($this->once())
            ->method('publishAll')
            ->with($this->callback(static fn (array $events): bool => 1 === count($events) && $events[0] instanceof QuestionUnpublishedEvent));

        $this->assertFalse($this->handler()->handle(new UpdateQuestionCommand(questionId: self::QUESTION_ID, published: false))->published);
    }

    public function testHandleRefusesToChangeVotedAnswers(): void
    {
        $this->repository = $this->createMock(QuestionRepositoryInterface::class);
        $repository = $this->repository;
        $repository->method('findById')->willReturn($this->createQuestion(votesA: 1));
        $repository->method('nextAnswerIdentity')->willReturn(AnswerId::fromString(self::NEW_ANSWER));
        $repository->expects($this->never())->method('save');

        $this->expectException(SurveyAnswersFrozenException::class);

        $this->handler()->handle(new UpdateQuestionCommand(
            questionId: self::QUESTION_ID,
            answers: [['id' => self::ANSWER_A, 'title' => 'PHP'], ['id' => null, 'title' => 'Go']],
        ));
    }

    public function testHandleThrowsForAnUnknownQuestion(): void
    {
        $this->repository = $this->createMock(QuestionRepositoryInterface::class);
        $repository = $this->repository;
        $repository->method('findById')->willReturn(null);
        $repository->expects($this->never())->method('save');

        $this->expectException(QuestionNotFoundException::class);

        $this->handler()->handle(new UpdateQuestionCommand(questionId: self::QUESTION_ID, published: true));
    }

    public function testHandleThrowsWhenTheTitleIsTaken(): void
    {
        $this->repository = $this->createMock(QuestionRepositoryInterface::class);
        $repository = $this->repository;
        $repository->method('findById')->willReturn($this->createQuestion());
        $repository->method('isTitleOrSlugTaken')->willReturn(true);
        $repository->expects($this->never())->method('save');

        $this->expectException(QuestionTitleAlreadyUsedException::class);

        $this->handler()->handle(new UpdateQuestionCommand(questionId: self::QUESTION_ID, title: 'Votre framework ?'));
    }

    public function testHandleRejectsAnInvalidAnswerIdBeforeDrawingAnyIdentifier(): void
    {
        $this->repository = $this->createMock(QuestionRepositoryInterface::class);
        $repository = $this->repository;
        $repository->expects($this->never())->method('nextAnswerIdentity');
        $repository->expects($this->never())->method('findById');

        $this->expectException(InvalidUuidException::class);

        $this->handler()->handle(new UpdateQuestionCommand(
            questionId: self::QUESTION_ID,
            answers: [['id' => null, 'title' => 'Go'], ['id' => 'not-a-uuid', 'title' => 'PHP']],
        ));
    }

    private function handler(DateTimeImmutable $now = new DateTimeImmutable('2026-12-18 10:00:00')): UpdateQuestionCommandHandler
    {
        $slugGenerator = $this->createStub(SlugGeneratorInterface::class);
        $slugGenerator->method('generate')->willReturn(Slug::fromString('votre-framework'));
        $clock = $this->createStub(ClockInterface::class);
        $clock->method('now')->willReturn($now);
        $transactional = $this->createStub(TransactionalInterface::class);
        $transactional->method('transactional')->willReturnCallback(static fn (callable $callback) => $callback());

        return new UpdateQuestionCommandHandler($this->repository, $slugGenerator, $clock, $transactional, $this->eventBus);
    }
}
