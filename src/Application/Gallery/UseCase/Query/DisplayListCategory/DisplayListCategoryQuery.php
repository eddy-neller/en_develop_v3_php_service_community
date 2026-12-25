<?php

declare(strict_types=1);

namespace App\Application\Gallery\UseCase\Query\DisplayListCategory;

use App\Application\Gallery\UseCase\Query\DisplayCategory\DisplayCategoryQuery;
use App\Application\Shared\CQRS\Query\CacheableQueryInterface;

final readonly class DisplayListCategoryQuery implements CacheableQueryInterface
{
    /** Champs triables : ceux de l'API en_develop_v2, plus le total de la branche. */
    public const array SORT_FIELDS = ['title', 'level', 'nbImage', 'nbImageTotal', 'createdAt'];

    private const int CACHE_TTL_SECONDS = 3600;

    /**
     * @param array<string, 'ASC'|'DESC'> $orderBy
     * @param int|null                    $level    0 pour les catégories racines
     * @param string|null                 $parentId les sous-catégories directes de cette catégorie
     * @param string|null                 $search   dans l'intitulé et la description, sans casse ni accents obligatoires
     */
    public function __construct(
        public ?string $page = null,
        public ?string $itemsPerPage = null,
        public array $orderBy = [],
        public ?int $level = null,
        public ?string $parentId = null,
        public ?string $search = null,
    ) {
    }

    public function cacheKey(): string
    {
        $orderBy = $this->orderBy;
        ksort($orderBy);

        return 'gallery-category-list-' . hash('sha256', serialize([
            'page' => $this->page,
            'itemsPerPage' => $this->itemsPerPage,
            'orderBy' => $orderBy,
            'level' => $this->level,
            'parentId' => $this->parentId,
            'search' => $this->search,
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
