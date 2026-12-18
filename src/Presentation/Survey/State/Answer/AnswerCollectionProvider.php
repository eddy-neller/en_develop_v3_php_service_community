<?php

declare(strict_types=1);

namespace App\Presentation\Survey\State\Answer;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Application\Shared\CQRS\Query\QueryBusInterface;
use App\Application\Survey\UseCase\Query\DisplayQuestion\DisplayQuestionQuery;
use App\Presentation\Shared\State\CollectionParameterNormalizerTrait;
use App\Presentation\Survey\ApiResource\SurveyAnswerResource;
use App\Presentation\Survey\Presenter\SurveyResourcePresenter;
use App\Presentation\Survey\Security\SurveyReader;

/**
 * Les réponses d'une question, lues avec elle : une question invisible au lecteur n'a pas de
 * réponses à lui montrer (404). Sans `question`, ou avec un identifiant mal formé, la question
 * demandée n'en est pas une (422).
 */
final readonly class AnswerCollectionProvider implements ProviderInterface
{
    use CollectionParameterNormalizerTrait;

    public function __construct(
        private QueryBusInterface $queryBus,
        private SurveyResourcePresenter $presenter,
        private SurveyReader $reader,
    ) {
    }

    /**
     * @return list<SurveyAnswerResource>
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array
    {
        $filters = $context['filters'] ?? [];
        if (!is_array($filters)) {
            $filters = [];
        }

        $questionId = $filters['question'] ?? null;

        $question = $this->queryBus->dispatch(new DisplayQuestionQuery(
            questionId: is_string($questionId) ? $questionId : '',
            includeUnpublished: $this->reader->isAdministrator(),
        ));

        $answers = $this->presenter->toAnswerResources($question);

        return ['ordre' => 'DESC'] === $this->normalizeOrderBy($filters['order'] ?? null, ['ordre']) ? array_reverse($answers) : $answers;
    }
}
