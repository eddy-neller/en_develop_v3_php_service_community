<?php

declare(strict_types=1);

namespace App\Application\Gallery\UseCase\Query\DisplayCategory;

use App\Application\Gallery\Port\CategoryRepositoryInterface;
use App\Application\Gallery\ReadModel\CategoryCatalog;
use App\Application\Gallery\ReadModel\CategoryItem;
use App\Application\Shared\CQRS\Query\QueryHandlerInterface;
use App\Domain\Gallery\ValueObject\CategoryId;

final readonly class DisplayCategoryQueryHandler implements QueryHandlerInterface
{
    public function __construct(
        private CategoryRepositoryInterface $repository,
    ) {
    }

    public function handle(DisplayCategoryQuery $query): CategoryItem
    {
        $categoryId = CategoryId::fromString($query->categoryId);

        return CategoryCatalog::of($this->repository->findAll())->item($categoryId->toString());
    }
}
