<?php

declare(strict_types=1);

namespace App\Application\Gallery\UseCase\Query\DisplayListCategory;

use App\Application\Gallery\Port\CategoryRepositoryInterface;
use App\Application\Gallery\ReadModel\CategoryCatalog;
use App\Application\Gallery\ReadModel\CategoryItem;
use App\Application\Gallery\ReadModel\CategoryList;
use App\Application\Shared\CQRS\Query\QueryHandlerInterface;
use App\Application\Shared\ReadModel\Pagination;
use App\Application\Shared\ReadModel\TextSearch;
use App\Domain\Gallery\ValueObject\CategoryId;

/**
 * Filtres, tri et pagination se font en mémoire, sur l'arbre entier chargé en une requête : le
 * niveau et le total de branche n'existent qu'une fois l'arbre construit, aucune requête SQL ne
 * pourrait trier dessus sans les recalculer.
 */
final readonly class DisplayListCategoryQueryHandler implements QueryHandlerInterface
{
    public function __construct(
        private CategoryRepositoryInterface $repository,
    ) {
    }

    public function handle(DisplayListCategoryQuery $query): CategoryList
    {
        $search = TextSearch::fromRaw($query->search);
        // Par `CategoryId`, qui ramène l'identifiant à la forme de l'arbre : en minuscules.
        $parentId = null !== $query->parentId ? CategoryId::fromString($query->parentId)->toString() : null;
        $items = array_values(array_filter(
            CategoryCatalog::of($this->repository->findAll())->items(),
            static fn (CategoryItem $item): bool => (null === $query->level || $item->level === $query->level)
                && (null === $parentId || $item->parentId === $parentId)
                && $search->matches($item->title, $item->description),
        ));

        // Par intitulé par défaut : l'ordre d'un menu.
        $orderBy = [] !== $query->orderBy ? $query->orderBy : ['title' => 'ASC'];
        usort($items, static function (CategoryItem $left, CategoryItem $right) use ($orderBy): int {
            foreach ($orderBy as $field => $direction) {
                $comparison = self::sortKey($field, $left) <=> self::sortKey($field, $right);

                if (0 !== $comparison) {
                    return 'DESC' === strtoupper($direction) ? -$comparison : $comparison;
                }
            }

            // Départage des ex aequo : sans clé totale, une catégorie pourrait apparaître sur deux pages.
            return $left->id <=> $right->id;
        });

        $pagination = Pagination::fromRaw($query->page, $query->itemsPerPage);
        $totalItems = count($items);

        return new CategoryList(
            items: array_slice($items, ($pagination->page - 1) * $pagination->itemsPerPage, $pagination->itemsPerPage),
            totalItems: $totalItems,
            totalPages: (int) ceil($totalItems / $pagination->itemsPerPage),
        );
    }

    /**
     * `null` pour un champ inconnu : il ne départage rien, et le champ suivant prend le relais. Le
     * titre se trie par son slug, sans casse ni accents : « Éclair » avant « zebra », puis « Zoo ».
     */
    private static function sortKey(string $field, CategoryItem $item): int|string|null
    {
        return match ($field) {
            'title' => $item->slug,
            'level' => $item->level,
            'nbImage' => $item->imageCount,
            'nbImageTotal' => $item->totalImageCount,
            'createdAt' => $item->createdAt->format('Y-m-d H:i:s.u'),
            default => null,
        };
    }
}
