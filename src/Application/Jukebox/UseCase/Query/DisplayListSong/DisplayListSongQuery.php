<?php

declare(strict_types=1);

namespace App\Application\Jukebox\UseCase\Query\DisplayListSong;

use App\Application\Jukebox\UseCase\Query\DisplaySong\DisplaySongQuery;
use App\Application\Shared\CQRS\Query\CacheableQueryInterface;

final readonly class DisplayListSongQuery implements CacheableQueryInterface
{
    /** Champs triables, repris de l'API en_develop_v2. */
    public const array SORT_FIELDS = ['title', 'nbListen', 'createdAt', 'category.title'];

    private const int CACHE_TTL_SECONDS = 3600;

    /**
     * @param array<string, 'ASC'|'DESC'> $orderBy
     * @param bool                        $includeSubcategories avec les morceaux de toute la branche sous `$categoryId`
     * @param string|null                 $search               dans le titre, sans casse ni accents obligatoires
     */
    public function __construct(
        public ?string $page = null,
        public ?string $itemsPerPage = null,
        public array $orderBy = [],
        public ?string $categoryId = null,
        public bool $includeSubcategories = false,
        public ?string $search = null,
    ) {
    }

    public function cacheKey(): string
    {
        $orderBy = $this->orderBy;
        ksort($orderBy);

        return 'jukebox-song-list-' . hash('sha256', serialize([
            'page' => $this->page,
            'itemsPerPage' => $this->itemsPerPage,
            'orderBy' => $orderBy,
            'categoryId' => $this->categoryId,
            'includeSubcategories' => $this->includeSubcategories,
            'search' => $this->search,
        ]));
    }

    public function cacheTtl(): int
    {
        return self::CACHE_TTL_SECONDS;
    }

    public function cacheTags(): array
    {
        return [DisplaySongQuery::CACHE_TAG];
    }
}
