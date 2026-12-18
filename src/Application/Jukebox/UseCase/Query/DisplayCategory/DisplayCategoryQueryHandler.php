<?php

declare(strict_types=1);

namespace App\Application\Jukebox\UseCase\Query\DisplayCategory;

use App\Application\Jukebox\Port\CategoryRepositoryInterface;
use App\Application\Jukebox\ReadModel\CategoryCatalog;
use App\Application\Jukebox\ReadModel\CategoryItem;
use App\Application\Shared\CQRS\Query\QueryHandlerInterface;
use App\Domain\Jukebox\ValueObject\CategoryId;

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
