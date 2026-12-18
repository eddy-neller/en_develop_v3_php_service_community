<?php

declare(strict_types=1);

namespace App\Application\Gallery\UseCase\Query\DisplayListImage;

use App\Application\Gallery\UseCase\Query\DisplayCategory\DisplayCategoryQuery;
use App\Application\Shared\CQRS\Query\CacheableQueryInterface;

final readonly class DisplayListImageQuery implements CacheableQueryInterface
{
    /** Champs triables, repris de l'API en_develop_v2. */
    public const array SORT_FIELDS = ['imageName', 'nbView', 'createdAt', 'category.title'];

    private const int CACHE_TTL_SECONDS = 3600;

    /**
     * @param array<string, 'ASC'|'DESC'> $orderBy
     * @param bool                        $includeSubcategories avec les images de toute la branche sous `$categoryId`
     */
    public function __construct(
        public ?string $page = null,
        public ?string $itemsPerPage = null,
        public array $orderBy = [],
        public ?string $categoryId = null,
        public bool $includeSubcategories = false,
    ) {
    }

    public function cacheKey(): string
    {
        $orderBy = $this->orderBy;
        ksort($orderBy);

        return 'gallery-image-list-' . hash('sha256', serialize([
            'page' => $this->page,
            'itemsPerPage' => $this->itemsPerPage,
            'orderBy' => $orderBy,
            'categoryId' => $this->categoryId,
            'includeSubcategories' => $this->includeSubcategories,
        ]));
    }

    public function cacheTtl(): int
    {
        return self::CACHE_TTL_SECONDS;
    }

    public function cacheTags(): array
    {
        return [DisplayCategoryQuery::CACHE_TAG];
    }
}
