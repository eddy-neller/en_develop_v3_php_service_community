<?php

declare(strict_types=1);

namespace App\Presentation\Forum\State\Category;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Application\Forum\UseCase\Query\DisplayListCategory\DisplayListCategoryQuery;
use App\Application\Shared\CQRS\Query\QueryBusInterface;
use App\Presentation\Forum\ApiResource\ForumCategoryResource;
use App\Presentation\Forum\Presenter\ForumResourcePresenter;

/**
 * Les racines par rang, chacune avec ses sous-catégories : tout le forum, sans pagination.
 * `q` ne garde que les catégories trouvées, et la racine d'une sous-catégorie trouvée.
 */
final readonly class CategoryCollectionProvider implements ProviderInterface
{
    public function __construct(
        private QueryBusInterface $queryBus,
        private ForumResourcePresenter $presenter,
    ) {
    }

    /**
     * @return list<ForumCategoryResource>
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array
    {
        $filters = $context['filters'] ?? [];
        $search = is_array($filters) ? $filters['q'] ?? null : null;

        $output = $this->queryBus->dispatch(new DisplayListCategoryQuery(search: is_string($search) ? $search : null));

        return array_map($this->presenter->toCategoryResource(...), $output->items);
    }
}
