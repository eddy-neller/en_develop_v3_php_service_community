<?php

declare(strict_types=1);

namespace App\Presentation\Forum\State\Topic;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Application\Forum\UseCase\Query\DisplayListTopic\DisplayListTopicQuery;
use App\Application\Shared\CQRS\Query\QueryBusInterface;
use App\Presentation\Forum\ApiResource\ForumTopicResource;
use App\Presentation\Forum\Presenter\ForumResourcePresenter;
use App\Presentation\Shared\State\CollectionParameterNormalizerTrait;
use Symfony\Component\HttpFoundation\Request;

/**
 * Sans `category`, le fil « derniers sujets » de tout le forum ; avec, les sujets de cette
 * catégorie, et ceux de ses sous-catégories si `includeSubcategories=true`. `q` cherche dans le titre
 * et le pseudo de l'auteur.
 */
final readonly class TopicCollectionProvider implements ProviderInterface
{
    use CollectionParameterNormalizerTrait;

    public function __construct(
        private QueryBusInterface $queryBus,
        private ForumResourcePresenter $presenter,
    ) {
    }

    /**
     * @return list<ForumTopicResource>
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array
    {
        $filters = $context['filters'] ?? [];
        if (!is_array($filters)) {
            $filters = [];
        }

        $category = $filters['category'] ?? null;
        $search = $filters['q'] ?? null;

        $output = $this->queryBus->dispatch(new DisplayListTopicQuery(
            page: $this->normalizePaginationParameter($filters['page'] ?? null),
            itemsPerPage: $this->normalizePaginationParameter($filters['itemsPerPage'] ?? null),
            categoryId: is_string($category) && '' !== $category ? $category : null,
            pinned: $this->normalizeFlag($filters['pinned'] ?? null),
            closed: $this->normalizeFlag($filters['closed'] ?? null),
            includeSubcategories: true === $this->normalizeFlag($filters['includeSubcategories'] ?? null),
            search: is_string($search) ? $search : null,
        ));

        $request = $context['request'] ?? null;
        if ($request instanceof Request) {
            $request->attributes->set('_total_items', $output->totalItems);
            $request->attributes->set('_total_pages', $output->totalPages);
        }

        return array_map($this->presenter->toTopicResource(...), $output->items);
    }

    /**
     * `true`/`false`/`1`/`0` ; toute autre valeur revient à ne pas filtrer.
     */
    private function normalizeFlag(mixed $value): ?bool
    {
        if (!is_string($value)) {
            return null;
        }

        return filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
    }
}
