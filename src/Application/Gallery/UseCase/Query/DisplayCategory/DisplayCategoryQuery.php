<?php

declare(strict_types=1);

namespace App\Application\Gallery\UseCase\Query\DisplayCategory;

use App\Application\Shared\CQRS\Query\CacheableQueryInterface;

final readonly class DisplayCategoryQuery implements CacheableQueryInterface
{
    /**
     * Les catégories de la galerie, fiches et listes. Un image déposé, déplacé ou supprimé
     * purge aussi ce tag : il change le total de toute sa branche, et chaque fiche de catégorie porte
     * ses ancêtres et ses enfants. Les images ont le leur (`DisplayImageQuery::CACHE_TAG`), seul purgé par
     * un compteur de vues.
     */
    public const string CACHE_TAG = 'gallery';

    private const int CACHE_TTL_SECONDS = 3600;

    public function __construct(
        public string $categoryId,
    ) {
    }

    public function cacheKey(): string
    {
        return 'gallery-category-item-' . $this->categoryId;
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
