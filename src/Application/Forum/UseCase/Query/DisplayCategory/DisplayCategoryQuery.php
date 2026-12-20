<?php

declare(strict_types=1);

namespace App\Application\Forum\UseCase\Query\DisplayCategory;

use App\Application\Shared\CQRS\Query\CacheableQueryInterface;

final readonly class DisplayCategoryQuery implements CacheableQueryInterface
{
    /**
     * Les catégories sous un tag : chaque message change le total et le dernier message de sa
     * catégorie et de sa racine. Une vue de sujet ne le purge pas, les catégories n'en affichent
     * aucune.
     */
    public const string CACHE_TAG = 'forum';

    private const int CACHE_TTL_SECONDS = 3600;

    public function __construct(
        public string $categoryId,
    ) {
    }

    public function cacheKey(): string
    {
        return 'forum-category-item-' . $this->categoryId;
    }

    public function cacheTtl(): int
    {
        return self::CACHE_TTL_SECONDS;
    }

    public function cacheTags(): array
    {
        return [self::CACHE_TAG];
    }
}
