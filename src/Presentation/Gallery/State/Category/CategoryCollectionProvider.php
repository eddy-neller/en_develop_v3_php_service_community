<?php

declare(strict_types=1);

namespace App\Presentation\Gallery\State\Category;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Application\Gallery\UseCase\Query\DisplayListCategory\DisplayListCategoryQuery;
use App\Application\Shared\CQRS\Query\QueryBusInterface;
use App\Presentation\Gallery\ApiResource\GalleryCategoryResource;
use App\Presentation\Gallery\Presenter\GalleryResourcePresenter;
use App\Presentation\Shared\State\CollectionParameterNormalizerTrait;
use Symfony\Component\HttpFoundation\Request;

/**
 * `level`, `parent` et `q` filtrent. Un niveau qui n'est pas un entier positif, ou une recherche qui
 * n'est pas une chaîne, revient à ne pas filtrer ; un parent mal formé est refusé avant d'arriver ici
 * (422).
 */
final readonly class CategoryCollectionProvider implements ProviderInterface
{
    use CollectionParameterNormalizerTrait;

    public function __construct(
        private QueryBusInterface $queryBus,
        private GalleryResourcePresenter $presenter,
    ) {
    }

    /**
     * @return list<GalleryCategoryResource>
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array
    {
        $filters = $context['filters'] ?? [];

        if (!is_array($filters)) {
            $filters = [];
        }

        $level = filter_var($filters['level'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        $parent = $filters['parent'] ?? null;
        $search = $filters['q'] ?? null;

        $output = $this->queryBus->dispatch(new DisplayListCategoryQuery(
            page: $this->normalizePaginationParameter($filters['page'] ?? null),
            itemsPerPage: $this->normalizePaginationParameter($filters['itemsPerPage'] ?? null),
            orderBy: $this->normalizeOrderBy($filters['order'] ?? null, DisplayListCategoryQuery::SORT_FIELDS),
            level: false === $level ? null : $level,
            parentId: is_string($parent) && '' !== $parent ? $parent : null,
            search: is_string($search) ? $search : null,
        ));

        $request = $context['request'] ?? null;

        if ($request instanceof Request) {
            $request->attributes->set('_total_items', $output->totalItems);
            $request->attributes->set('_total_pages', $output->totalPages);
        }

        return array_map($this->presenter->toCategoryResource(...), $output->items);
    }
}
