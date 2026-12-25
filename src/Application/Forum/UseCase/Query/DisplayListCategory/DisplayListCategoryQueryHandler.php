<?php

declare(strict_types=1);

namespace App\Application\Forum\UseCase\Query\DisplayListCategory;

use App\Application\Forum\Port\CategoryRepositoryInterface;
use App\Application\Forum\Port\ForumActivityReaderInterface;
use App\Application\Forum\Port\ForumAuthorDirectoryInterface;
use App\Application\Forum\ReadModel\CategoryBoard;
use App\Application\Forum\ReadModel\CategoryItem;
use App\Application\Forum\ReadModel\CategoryList;
use App\Application\Shared\CQRS\Query\QueryHandlerInterface;
use App\Application\Shared\ReadModel\TextSearch;

/**
 * Les racines par rang, chacune avec ses sous-catégories : la page d'accueil du forum. Trois
 * requêtes en tout, quel que soit le nombre de catégories. Une recherche se fait donc en mémoire :
 * elle garde les catégories trouvées, et la racine d'une sous-catégorie trouvée, pour la situer.
 */
final readonly class DisplayListCategoryQueryHandler implements QueryHandlerInterface
{
    public function __construct(
        private CategoryRepositoryInterface $categories,
        private ForumActivityReaderInterface $activity,
        private ForumAuthorDirectoryInterface $authors,
    ) {
    }

    public function handle(DisplayListCategoryQuery $query): CategoryList
    {
        $activity = $this->activity->categories();

        $roots = CategoryBoard::of($this->categories->findAll(), $activity, $this->authors->findByIds(CategoryBoard::authorIdsOf($activity)))->roots();

        $search = TextSearch::fromRaw($query->search);
        $isFound = static fn (CategoryItem $item): bool => $search->matches($item->name, $item->description);

        $found = [];
        foreach ($roots as $root) {
            $children = array_values(array_filter($root->children, $isFound));

            if ([] !== $children || $isFound($root)) {
                $found[] = $root->withChildren($children);
            }
        }

        return new CategoryList($found);
    }
}
