<?php

declare(strict_types=1);

namespace App\Presentation\Jukebox\State\Song;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Application\Jukebox\UseCase\Query\DisplayListSong\DisplayListSongQuery;
use App\Application\Shared\CQRS\Query\QueryBusInterface;
use App\Presentation\Jukebox\ApiResource\JukeboxSongResource;
use App\Presentation\Jukebox\Presenter\JukeboxResourcePresenter;
use App\Presentation\Shared\State\CollectionParameterNormalizerTrait;
use Symfony\Component\HttpFoundation\Request;

/**
 * `category` filtre sur une catégorie, `includeSubcategories=true` l'étend à toute sa branche, `q`
 * cherche dans le titre. Une catégorie qui n'est pas un UUID répond 422, comme un identifiant mal
 * formé ailleurs.
 */
final readonly class SongCollectionProvider implements ProviderInterface
{
    use CollectionParameterNormalizerTrait;

    public function __construct(
        private QueryBusInterface $queryBus,
        private JukeboxResourcePresenter $presenter,
    ) {
    }

    /**
     * @return list<JukeboxSongResource>
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array
    {
        $filters = $context['filters'] ?? [];

        if (!is_array($filters)) {
            $filters = [];
        }

        $search = $filters['q'] ?? null;

        $output = $this->queryBus->dispatch(new DisplayListSongQuery(
            page: $this->normalizePaginationParameter($filters['page'] ?? null),
            itemsPerPage: $this->normalizePaginationParameter($filters['itemsPerPage'] ?? null),
            orderBy: $this->normalizeOrderBy($filters['order'] ?? null, DisplayListSongQuery::SORT_FIELDS),
            categoryId: $this->normalizeCategory($filters['category'] ?? null),
            includeSubcategories: true === filter_var($filters['includeSubcategories'] ?? null, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE),
            search: is_string($search) ? $search : null,
        ));

        $request = $context['request'] ?? null;

        if ($request instanceof Request) {
            $request->attributes->set('_total_items', $output->totalItems);
            $request->attributes->set('_total_pages', $output->totalPages);
        }

        return array_map($this->presenter->toSongResource(...), $output->items);
    }

    private function normalizeCategory(mixed $value): ?string
    {
        return is_string($value) && '' !== $value ? $value : null;
    }
}
