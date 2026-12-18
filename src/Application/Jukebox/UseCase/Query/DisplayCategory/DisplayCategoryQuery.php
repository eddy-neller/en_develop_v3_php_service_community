<?php

declare(strict_types=1);

namespace App\Application\Jukebox\UseCase\Query\DisplayCategory;

use App\Application\Shared\CQRS\Query\CacheableQueryInterface;

final readonly class DisplayCategoryQuery implements CacheableQueryInterface
{
    /**
     * Un seul tag pour tout le jukebox, catégories et morceaux : un morceau déposé change le total
     * de toute sa branche, et chaque fiche de catégorie porte ses ancêtres et ses enfants. Purger
     * plus finement demanderait de connaître la forme de l'arbre au moment de purger.
     */
    public const string CACHE_TAG = 'jukebox';

    private const int CACHE_TTL_SECONDS = 3600;

    public function __construct(
        public string $categoryId,
    ) {
    }

    public function cacheKey(): string
    {
        return 'jukebox-category-item-' . $this->categoryId;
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
