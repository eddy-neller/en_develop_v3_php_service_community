<?php

declare(strict_types=1);

namespace App\Application\Forum\UseCase\Query\DisplayListCategory;

use App\Application\Forum\UseCase\Query\DisplayCategory\DisplayCategoryQuery;
use App\Application\Shared\CQRS\Query\CacheableQueryInterface;

/**
 * Tout le forum en une page : quelques dizaines de catégories au plus, donc pas de pagination.
 */
final readonly class DisplayListCategoryQuery implements CacheableQueryInterface
{
    private const int CACHE_TTL_SECONDS = 3600;

    /**
     * @param string|null $search dans le nom et la description, sans casse ni accents obligatoires
     */
    public function __construct(
        public ?string $search = null,
    ) {
    }

    public function cacheKey(): string
    {
        return 'forum-category-list' . (null === $this->search ? '' : '-' . hash('sha256', $this->search));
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
