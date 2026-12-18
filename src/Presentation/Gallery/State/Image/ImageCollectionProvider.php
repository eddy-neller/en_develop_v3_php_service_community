<?php

declare(strict_types=1);

namespace App\Presentation\Gallery\State\Image;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Application\Gallery\UseCase\Query\DisplayListImage\DisplayListImageQuery;
use App\Application\Shared\CQRS\Query\QueryBusInterface;
use App\Presentation\Gallery\ApiResource\GalleryImageResource;
use App\Presentation\Gallery\Presenter\GalleryResourcePresenter;
use App\Presentation\Shared\State\CollectionParameterNormalizerTrait;
use Symfony\Component\HttpFoundation\Request;

/**
 * `category` filtre sur une catégorie, `includeSubcategories=true` l'étend à toute sa branche. Une
 * catégorie qui n'est pas un UUID répond 422, comme un identifiant mal formé ailleurs.
 */
final readonly class ImageCollectionProvider implements ProviderInterface
{
    use CollectionParameterNormalizerTrait;

    public function __construct(
        private QueryBusInterface $queryBus,
        private GalleryResourcePresenter $presenter,
    ) {
    }

    /**
     * @return list<GalleryImageResource>
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array
    {
        $filters = $context['filters'] ?? [];

        if (!is_array($filters)) {
            $filters = [];
        }

        $output = $this->queryBus->dispatch(new DisplayListImageQuery(
            page: $this->normalizePaginationParameter($filters['page'] ?? null),
            itemsPerPage: $this->normalizePaginationParameter($filters['itemsPerPage'] ?? null),
            orderBy: $this->normalizeOrderBy($filters['order'] ?? null, DisplayListImageQuery::SORT_FIELDS),
            categoryId: $this->normalizeCategory($filters['category'] ?? null),
            includeSubcategories: true === filter_var($filters['includeSubcategories'] ?? null, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE),
        ));

        $request = $context['request'] ?? null;

        if ($request instanceof Request) {
            $request->attributes->set('_total_items', $output->totalItems);
            $request->attributes->set('_total_pages', $output->totalPages);
        }

        return array_map($this->presenter->toImageResource(...), $output->items);
    }

    private function normalizeCategory(mixed $value): ?string
    {
        return is_string($value) && '' !== $value ? $value : null;
    }
}
