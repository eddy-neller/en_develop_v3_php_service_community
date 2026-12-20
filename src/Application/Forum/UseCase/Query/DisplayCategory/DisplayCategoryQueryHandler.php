<?php

declare(strict_types=1);

namespace App\Application\Forum\UseCase\Query\DisplayCategory;

use App\Application\Forum\Port\CategoryRepositoryInterface;
use App\Application\Forum\Port\ForumActivityReaderInterface;
use App\Application\Forum\Port\ForumAuthorDirectoryInterface;
use App\Application\Forum\ReadModel\CategoryBoard;
use App\Application\Forum\ReadModel\CategoryItem;
use App\Application\Shared\CQRS\Query\QueryHandlerInterface;
use App\Domain\Forum\ValueObject\CategoryId;

/**
 * Une catégorie et ses sous-catégories.
 */
final readonly class DisplayCategoryQueryHandler implements QueryHandlerInterface
{
    public function __construct(
        private CategoryRepositoryInterface $categories,
        private ForumActivityReaderInterface $activity,
        private ForumAuthorDirectoryInterface $authors,
    ) {
    }

    public function handle(DisplayCategoryQuery $query): CategoryItem
    {
        $categoryId = CategoryId::fromString($query->categoryId);
        $activity = $this->activity->categories();

        return CategoryBoard::of($this->categories->findAll(), $activity, $this->authors->findByIds(CategoryBoard::authorIdsOf($activity)))
            ->item($categoryId->toString());
    }
}
