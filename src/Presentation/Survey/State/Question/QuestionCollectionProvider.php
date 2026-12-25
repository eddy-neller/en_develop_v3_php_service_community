<?php

declare(strict_types=1);

namespace App\Presentation\Survey\State\Question;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Application\Shared\CQRS\Query\QueryBusInterface;
use App\Application\Survey\UseCase\Query\DisplayListQuestion\DisplayListQuestionQuery;
use App\Presentation\Shared\State\CollectionParameterNormalizerTrait;
use App\Presentation\Survey\ApiResource\SurveyQuestionResource;
use App\Presentation\Survey\Presenter\SurveyResourcePresenter;
use App\Presentation\Survey\Security\SurveyReader;
use Symfony\Component\HttpFoundation\Request;

/**
 * Une seule URL pour tous : un visiteur n'y voit que les questions publiées, un administrateur les
 * voit toutes. `published` et `q` (question et réponses) filtrent ce que chacun voit.
 */
final readonly class QuestionCollectionProvider implements ProviderInterface
{
    use CollectionParameterNormalizerTrait;

    public function __construct(
        private QueryBusInterface $queryBus,
        private SurveyResourcePresenter $presenter,
        private SurveyReader $reader,
    ) {
    }

    /**
     * @return list<SurveyQuestionResource>
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array
    {
        $filters = $context['filters'] ?? [];
        if (!is_array($filters)) {
            $filters = [];
        }

        $search = $filters['q'] ?? null;

        $output = $this->queryBus->dispatch(new DisplayListQuestionQuery(
            page: $this->normalizePaginationParameter($filters['page'] ?? null),
            itemsPerPage: $this->normalizePaginationParameter($filters['itemsPerPage'] ?? null),
            orderBy: $this->normalizeOrderBy($filters['order'] ?? null, DisplayListQuestionQuery::SORT_FIELDS),
            published: $this->normalizePublished($filters['published'] ?? null),
            includeUnpublished: $this->reader->isAdministrator(),
            search: is_string($search) ? $search : null,
        ));

        $request = $context['request'] ?? null;
        if ($request instanceof Request) {
            $request->attributes->set('_total_items', $output->totalItems);
            $request->attributes->set('_total_pages', $output->totalPages);
        }

        $items = [];
        foreach ($output->items as $question) {
            $items[] = $this->presenter->toQuestionResource($question);
        }

        return $items;
    }

    /**
     * `true`/`false`/`1`/`0` ; toute autre valeur revient à ne pas filtrer.
     */
    private function normalizePublished(mixed $value): ?bool
    {
        if (!is_string($value)) {
            return null;
        }

        return filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
    }
}
