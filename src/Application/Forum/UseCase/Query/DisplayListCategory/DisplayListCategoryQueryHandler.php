<?php

declare(strict_types=1);

namespace App\Application\Forum\UseCase\Query\DisplayListCategory;

use App\Application\Forum\Port\CategoryRepositoryInterface;
use App\Application\Forum\Port\ForumActivityReaderInterface;
use App\Application\Forum\Port\ForumAuthorDirectoryInterface;
use App\Application\Forum\ReadModel\CategoryBoard;
use App\Application\Forum\ReadModel\CategoryList;
use App\Application\Shared\CQRS\Query\QueryHandlerInterface;

/**
 * Les racines par rang, chacune avec ses sous-catégories : la page d'accueil du forum. Trois
 * requêtes en tout, quel que soit le nombre de catégories.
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

        return new CategoryList(
            CategoryBoard::of($this->categories->findAll(), $activity, $this->authors->findByIds(CategoryBoard::authorIdsOf($activity)))->roots(),
        );
    }
}
