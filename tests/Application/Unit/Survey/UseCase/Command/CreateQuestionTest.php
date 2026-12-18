<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Survey\UseCase\Command;

use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\SlugGeneratorInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Application\Survey\Port\QuestionRepositoryInterface;
use App\Application\Survey\UseCase\Command\CreateQuestion\CreateQuestionCommand;
use App\Application\Survey\UseCase\Command\CreateQuestion\CreateQuestionCommandHandler;
use App\Domain\SharedKernel\ValueObject\Slug;
use App\Domain\Survey\Event\QuestionCreatedEvent;
use App\Domain\Survey\Event\QuestionPublishedEvent;
use App\Domain\Survey\Exception\InvalidAnswerListException;
use App\Domain\Survey\Exception\InvalidAnswerTitleException;
use App\Domain\Survey\Exception\QuestionTitleAlreadyUsedException;
use App\Domain\Survey\Model\Question;
use App\Domain\Survey\ValueObject\AnswerId;
use App\Domain\Survey\ValueObject\QuestionId;
use App\Domain\Survey\ValueObject\QuestionTitle;
use DateTimeImmutable;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

final class CreateQuestionTest extends TestCase
{
    private const string QUESTION_ID = '550e8400-e29b-41d4-a716-446655440000';

    private const string ANSWER_A = '550e8400-e29b-41d4-a716-4466554400a1';

    private const string ANSWER_B = '550e8400-e29b-41d4-a716-4466554400b2';

    private QuestionRepositoryInterface&Stub $repository;

    private TransactionalInterface&Stub $transactional;

    private DomainEventBusInterface&Stub $eventBus;

    protected function setUp(): void
    {
        $this->repository = $this->createStub(QuestionRepositoryInterface::class);
        $this->transactional = $this->createStub(TransactionalInterface::class);
        $this->transactional->method('transactional')->willReturnCallback(static fn (callable $callback) => $callback());
        $this->eventBus = $this->createStub(DomainEventBusInterface::class);
    }

    public function testHandleCreatesAnUnpublishedQuestionWithItsAnswers(): void
    {
        $now = new DateTimeImmutable('2026-12-18 10:00:00');
        $this->repository = $this->createMock(QuestionRepositoryInterface::class);
        $repository = $this->repository;
        $repository->expects($this->once())->method('nextIdentity')->willReturn(QuestionId::fromString(self::QUESTION_ID));
        $repository->expects($this->exactly(2))->method('nextAnswerIdentity')->willReturnOnConsecutiveCalls(
            AnswerId::fromString(self::ANSWER_A),
            AnswerId::fromString(self::ANSWER_B),
        );
        $repository->expects($this->once())
            ->method('isTitleOrSlugTaken')
            ->with(
                $this->callback(static fn (QuestionTitle $title): bool => 'Votre langage préféré ?' === $title->toString()),
                $this->callback(static fn (Slug $slug): bool => 'votre-langage-prefere' === $slug->toString()),
            )
            ->willReturn(false);
        $repository->expects($this->once())
            ->method('add')
            ->with($this->callback(static fn (Question $question): bool => !$question->isPublished()));
        $this->eventBus = $this->createMock(DomainEventBusInterface::class);
        $eventBus = $this->eventBus;
        $eventBus->expects($this->once())
            ->method('publishAll')
            ->with($this->callback(static fn (array $events): bool => 1 === count($events) && $events[0] instanceof QuestionCreatedEvent));

        $item = $this->handler($now)->handle(new CreateQuestionCommand(title: 'Votre langage préféré ?', answers: ['PHP', ' Python ']));

        $this->assertSame(self::QUESTION_ID, $item->id);
        $this->assertSame('votre-langage-prefere', $item->slug);
        $this->assertFalse($item->published);
        $this->assertSame(0, $item->voteCount);
        $this->assertSame([self::ANSWER_A, self::ANSWER_B], array_map(static fn ($answer): string => $answer->id, $item->answers));
        $this->assertSame(['PHP', 'Python'], array_map(static fn ($answer): string => $answer->title, $item->answers));
        $this->assertSame([0, 1], array_map(static fn ($answer): int => $answer->position, $item->answers));
        $this->assertSame($now, $item->createdAt);
    }

    public function testHandlePublishesAtOnceWhenAsked(): void
    {
        $this->repository->method('nextIdentity')->willReturn(QuestionId::fromString(self::QUESTION_ID));
        $this->repository->method('nextAnswerIdentity')->willReturnOnConsecutiveCalls(AnswerId::fromString(self::ANSWER_A), AnswerId::fromString(self::ANSWER_B));
        $this->eventBus = $this->createMock(DomainEventBusInterface::class);
        $eventBus = $this->eventBus;
        $eventBus->expects($this->once())
            ->method('publishAll')
            ->with($this->callback(static fn (array $events): bool => 2 === count($events)
                && $events[0] instanceof QuestionCreatedEvent
                && $events[1] instanceof QuestionPublishedEvent));

        $item = $this->handler()->handle(new CreateQuestionCommand(title: 'Votre langage préféré ?', answers: ['PHP', 'Python'], published: true));

        $this->assertTrue($item->published);
    }

    public function testHandleThrowsWhenTheTitleIsTaken(): void
    {
        $this->repository = $this->createMock(QuestionRepositoryInterface::class);
        $repository = $this->repository;
        $repository->method('nextIdentity')->willReturn(QuestionId::fromString(self::QUESTION_ID));
        $repository->method('nextAnswerIdentity')->willReturnOnConsecutiveCalls(AnswerId::fromString(self::ANSWER_A), AnswerId::fromString(self::ANSWER_B));
        $repository->expects($this->once())->method('isTitleOrSlugTaken')->willReturn(true);
        $repository->expects($this->never())->method('add');
        $this->eventBus = $this->createMock(DomainEventBusInterface::class);
        $eventBus = $this->eventBus;
        $eventBus->expects($this->never())->method('publishAll');

        $this->expectException(QuestionTitleAlreadyUsedException::class);

        $this->handler()->handle(new CreateQuestionCommand(title: 'Votre langage préféré ?', answers: ['PHP', 'Python']));
    }

    public function testHandleRejectsAnInvalidAnswerBeforeDrawingAnyIdentifier(): void
    {
        $this->repository = $this->createMock(QuestionRepositoryInterface::class);
        $repository = $this->repository;
        $repository->expects($this->never())->method('nextIdentity');
        $repository->expects($this->never())->method('nextAnswerIdentity');

        $this->expectException(InvalidAnswerTitleException::class);

        $this->handler()->handle(new CreateQuestionCommand(title: 'Votre langage préféré ?', answers: ['PHP', 'x']));
    }

    public function testHandleRejectsTooFewAnswersBeforeAnyTransaction(): void
    {
        $this->repository->method('nextIdentity')->willReturn(QuestionId::fromString(self::QUESTION_ID));
        $this->repository->method('nextAnswerIdentity')->willReturn(AnswerId::fromString(self::ANSWER_A));
        $this->transactional = $this->createMock(TransactionalInterface::class);
        $transactional = $this->transactional;
        $transactional->expects($this->never())->method('transactional');

        $this->expectException(InvalidAnswerListException::class);

        $this->handler()->handle(new CreateQuestionCommand(title: 'Votre langage préféré ?', answers: ['PHP']));
    }

    private function handler(DateTimeImmutable $now = new DateTimeImmutable('2026-12-18 10:00:00')): CreateQuestionCommandHandler
    {
        $slugGenerator = $this->createStub(SlugGeneratorInterface::class);
        $slugGenerator->method('generate')->willReturn(Slug::fromString('votre-langage-prefere'));
        $clock = $this->createStub(ClockInterface::class);
        $clock->method('now')->willReturn($now);

        return new CreateQuestionCommandHandler($this->repository, $slugGenerator, $clock, $this->transactional, $this->eventBus);
    }
}
