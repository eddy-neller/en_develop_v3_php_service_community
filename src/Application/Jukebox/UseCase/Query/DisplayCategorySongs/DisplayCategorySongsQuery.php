<?php

declare(strict_types=1);

namespace App\Application\Jukebox\UseCase\Query\DisplayCategorySongs;

use App\Application\Jukebox\UseCase\Query\DisplayCategory\DisplayCategoryQuery;
use App\Application\Jukebox\UseCase\Query\DisplaySong\DisplaySongQuery;
use App\Application\Shared\CQRS\Query\CacheableQueryInterface;

/**
 * Tous les morceaux d'une catégorie, pour que le lecteur puisse la jouer en entier. Pas de
 * `Pagination`, dont le plafond couperait la liste : le client ne choisit pas la taille de la
 * réponse, c'est la catégorie qui la fixe, et seul l'administrateur y range des morceaux.
 */
final readonly class DisplayCategorySongsQuery implements CacheableQueryInterface
{
    private const int CACHE_TTL_SECONDS = 3600;

    public function __construct(
        public string $categoryId,
    ) {
    }

    public function cacheKey(): string
    {
        return 'jukebox-category-songs-' . $this->categoryId;
    }

    public function cacheTtl(): int
    {
        return self::CACHE_TTL_SECONDS;
    }

    /**
     * Le tag des catégories aussi : une catégorie supprimée doit répondre 404, pas sa liste en cache.
     */
    public function cacheTags(): array
    {
        return [DisplaySongQuery::CACHE_TAG, DisplayCategoryQuery::CACHE_TAG];
    }
}
