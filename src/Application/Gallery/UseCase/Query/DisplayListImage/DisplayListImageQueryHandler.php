<?php

declare(strict_types=1);

namespace App\Application\Gallery\UseCase\Query\DisplayListImage;

use App\Application\Gallery\Port\ImageRepositoryInterface;
use App\Application\Gallery\ReadModel\ImageItem;
use App\Application\Gallery\ReadModel\ImageList;
use App\Application\Shared\CQRS\Query\QueryHandlerInterface;
use App\Application\Shared\ReadModel\Pagination;
use App\Domain\Gallery\ValueObject\CategoryId;

final readonly class DisplayListImageQueryHandler implements QueryHandlerInterface
{
    public function __construct(
        private ImageRepositoryInterface $images,
    ) {
    }

    public function handle(DisplayListImageQuery $query): ImageList
    {
        // Les plus récentes d'abord, comme dans l'API en_develop_v2.
        $orderBy = [] !== $query->orderBy ? $query->orderBy : ['createdAt' => 'DESC'];
        $pagination = Pagination::fromRaw($query->page, $query->itemsPerPage);

        $result = $this->images->list(
            category: null !== $query->categoryId ? CategoryId::fromString($query->categoryId) : null,
            includeSubcategories: $query->includeSubcategories,
            orderBy: $orderBy,
            page: $pagination->page,
            itemsPerPage: $pagination->itemsPerPage,
        );

        return new ImageList(
            items: array_map(ImageItem::fromImage(...), $result['items']),
            totalItems: $result['totalItems'],
            totalPages: $result['totalPages'],
        );
    }
}
