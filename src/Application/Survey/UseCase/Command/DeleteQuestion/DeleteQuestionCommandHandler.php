<?php

declare(strict_types=1);

namespace App\Application\Survey\UseCase\Command\DeleteQuestion;

use App\Application\Shared\CQRS\Command\CommandHandlerInterface;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Application\Survey\Port\QuestionRepositoryInterface;
use App\Domain\Survey\Exception\QuestionNotFoundException;
use App\Domain\Survey\Model\Question;
use App\Domain\Survey\ValueObject\QuestionId;

/**
 * La question part avec ses réponses et leurs votes.
 */
final readonly class DeleteQuestionCommandHandler implements CommandHandlerInterface
{
    public function __construct(
        private QuestionRepositoryInterface $repository,
        private ClockInterface $clock,
        private TransactionalInterface $transactional,
        private DomainEventBusInterface $eventBus,
    ) {
    }

    public function handle(DeleteQuestionCommand $command): void
    {
        $questionId = QuestionId::fromString($command->questionId);

        $this->transactional->transactional(function () use ($questionId): void {
            $question = $this->repository->findById($questionId);

            if (!$question instanceof Question) {
                throw new QuestionNotFoundException();
            }

            $question->delete($this->clock->now());

            $this->repository->delete($question);
            $this->eventBus->publishAll($question->releaseEvents());
        });
    }
}
