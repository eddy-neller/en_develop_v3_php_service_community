<?php

declare(strict_types=1);

namespace App\Application\Portfolio\UseCase\Query\DisplayListSite;

use App\Application\Portfolio\UseCase\Query\DisplaySite\DisplaySiteQuery;
use App\Application\Shared\CQRS\Query\CacheableQueryInterface;

final readonly class DisplayListSiteQuery implements CacheableQueryInterface
{
    /** Champs triables, repris de l'API en_develop_v2 (`nbClic` compris). */
    public const array SORT_FIELDS = ['title', 'date', 'nbClic', 'published', 'createdAt'];

    private const int CACHE_TTL_SECONDS = 3600;

    /**
     * @param array<string, 'ASC'|'DESC'> $orderBy
     * @param bool|null                   $published          filtre demandé ; ignoré sans `$includeUnpublished`
     * @param bool                        $includeUnpublished vrai pour un administrateur
     * @param string|null                 $search             dans le titre, la description, le rôle, la technologie et l'url, sans casse ni accents obligatoires
     */
    public function __construct(
        public ?string $page = null,
        public ?string $itemsPerPage = null,
        public array $orderBy = [],
        public ?bool $published = null,
        public bool $includeUnpublished = false,
        public ?string $search = null,
    ) {
    }

    public function cacheKey(): string
    {
        $orderBy = $this->orderBy;
        ksort($orderBy);

        return 'portfolio-site-list-' . hash('sha256', serialize([
            'page' => $this->page,
            'itemsPerPage' => $this->itemsPerPage,
            'orderBy' => $orderBy,
            'published' => $this->published,
            'includeUnpublished' => $this->includeUnpublished,
            'search' => $this->search,
        ]));
    }

    public function cacheTtl(): int
    {
        return self::CACHE_TTL_SECONDS;
    }

    public function cacheTags(): array
    {
        return [DisplaySiteQuery::CACHE_TAG];
    }
}
