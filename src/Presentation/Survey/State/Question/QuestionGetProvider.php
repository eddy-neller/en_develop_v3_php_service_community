<?php

declare(strict_types=1);

namespace App\Presentation\Survey\State\Question;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Application\Shared\CQRS\Query\QueryBusInterface;
use App\Application\Survey\UseCase\Query\DisplayQuestion\DisplayQuestionQuery;
use App\Presentation\Shared\State\PresentationErrorCode;
use App\Presentation\Survey\ApiResource\SurveyQuestionResource;
use App\Presentation\Survey\Presenter\SurveyResourcePresenter;
use App\Presentation\Survey\Security\SurveyReader;
use LogicException;

final readonly class QuestionGetProvider implements ProviderInterface
{
    public function __construct(
        private QueryBusInterface $queryBus,
        private SurveyResourcePresenter $presenter,
        private SurveyReader $reader,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): SurveyQuestionResource
    {
        $questionId = $uriVariables['id'] ?? null;

        if (!is_string($questionId) || '' === $questionId) {
            throw new LogicException(PresentationErrorCode::INVALID_INPUT->value);
        }

        return $this->presenter->toQuestionResource($this->queryBus->dispatch(new DisplayQuestionQuery(
            questionId: $questionId,
            includeUnpublished: $this->reader->isAdministrator(),
        )));
    }
}
