<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Survey\UseCase\Command;

use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Application\Survey\Port\QuestionRepositoryInterface;
use App\Application\Survey\UseCase\Command\DeleteQuestion\DeleteQuestionCommand;
use App\Application\Survey\UseCase\Command\DeleteQuestion\DeleteQuestionCommandHandler;
use App\Domain\Survey\Event\QuestionDeletedEvent;
use App\Domain\Survey\Exception\QuestionNotFoundException;
use App\Domain\Survey\Model\Question;
use App\Tests\Application\Unit\Survey\QuestionFactoryTrait;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class DeleteQuestionTest extends TestCase
{
    use QuestionFactoryTrait;

    public function testHandleDeletesTheQuestionAndPublishesTheFact(): void
    {
        $repository = $this->createMock(QuestionRepositoryInterface::class);
        $repository->method('findById')->willReturn($this->createQuestion());
        $repository->expects($this->once())
            ->method('delete')
            ->with($this->callback(static fn (Question $question): bool => self::QUESTION_ID === $question->getId()->toString()));
        $eventBus = $this->createMock(DomainEventBusInterface::class);
        $eventBus->expects($this->once())
            ->method('publishAll')
            ->with($this->callback(static fn (array $events): bool => 1 === count($events) && $events[0] instanceof QuestionDeletedEvent));

        $this->handler($repository, $eventBus)->handle(new DeleteQuestionCommand(self::QUESTION_ID));
    }

    public function testHandleThrowsForAnUnknownQuestion(): void
    {
        $repository = $this->createMock(QuestionRepositoryInterface::class);
        $repository->method('findById')->willReturn(null);
        $repository->expects($this->never())->method('delete');

        $this->expectException(QuestionNotFoundException::class);

        $this->handler($repository, $this->createStub(DomainEventBusInterface::class))->handle(new DeleteQuestionCommand(self::QUESTION_ID));
    }

    private function handler(QuestionRepositoryInterface $repository, DomainEventBusInterface $eventBus): DeleteQuestionCommandHandler
    {
        $clock = $this->createStub(ClockInterface::class);
        $clock->method('now')->willReturn(new DateTimeImmutable('2026-12-18 10:00:00'));
        $transactional = $this->createStub(TransactionalInterface::class);
        $transactional->method('transactional')->willReturnCallback(static fn (callable $callback) => $callback());

        return new DeleteQuestionCommandHandler($repository, $clock, $transactional, $eventBus);
    }
}
