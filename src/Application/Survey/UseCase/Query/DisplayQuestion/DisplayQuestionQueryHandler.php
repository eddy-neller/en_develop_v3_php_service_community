<?php

declare(strict_types=1);

namespace App\Application\Survey\UseCase\Query\DisplayQuestion;

use App\Application\Shared\CQRS\Query\QueryHandlerInterface;
use App\Application\Survey\Port\QuestionRepositoryInterface;
use App\Application\Survey\ReadModel\QuestionItem;
use App\Domain\Survey\Exception\QuestionNotFoundException;
use App\Domain\Survey\Model\Question;
use App\Domain\Survey\ValueObject\QuestionId;

final readonly class DisplayQuestionQueryHandler implements QueryHandlerInterface
{
    public function __construct(
        private QuestionRepositoryInterface $repository,
    ) {
    }

    public function handle(DisplayQuestionQuery $query): QuestionItem
    {
        $question = $this->repository->findById(QuestionId::fromString($query->questionId));

        if (!$question instanceof Question || !$question->isVisibleTo($query->includeUnpublished)) {
            throw new QuestionNotFoundException();
        }

        return QuestionItem::fromQuestion($question);
    }
}
