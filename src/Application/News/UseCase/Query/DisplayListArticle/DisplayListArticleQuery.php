<?php

declare(strict_types=1);

namespace App\Application\News\UseCase\Query\DisplayListArticle;

use App\Application\News\UseCase\Query\DisplayArticle\DisplayArticleQuery;
use App\Application\News\UseCase\Query\DisplayArticle\NewsReaderKey;
use App\Application\Shared\CQRS\Query\CacheableQueryInterface;

final readonly class DisplayListArticleQuery implements CacheableQueryInterface
{
    /** Champs triables, repris de l'API en_develop_v2. */
    public const array SORT_FIELDS = ['title', 'nbComment', 'published', 'createdAt'];

    private const int CACHE_TTL_SECONDS = 3600;

    /**
     * @param array<string, 'ASC'|'DESC'> $orderBy
     * @param bool|null                   $published          filtre appliqué à ce que le lecteur peut voir
     * @param string|null                 $viewerId           compte du lecteur : il voit aussi ses articles en attente
     * @param bool                        $includeUnpublished vrai pour un administrateur : il les voit tous
     * @param string|null                 $search             dans le titre et le contenu, en toute langue, et le pseudo de l'auteur, sans casse ni accents obligatoires
     */
    public function __construct(
        public ?string $page = null,
        public ?string $itemsPerPage = null,
        public array $orderBy = [],
        public ?bool $published = null,
        public ?string $viewerId = null,
        public bool $includeUnpublished = false,
        public ?string $search = null,
    ) {
    }

    public function cacheKey(): string
    {
        $orderBy = $this->orderBy;
        ksort($orderBy);

        return 'news-article-list-' . hash('sha256', serialize([
            'page' => $this->page,
            'itemsPerPage' => $this->itemsPerPage,
            'orderBy' => $orderBy,
            'published' => $this->published,
            'search' => $this->search,
            'reader' => NewsReaderKey::of($this->viewerId, $this->includeUnpublished),
        ]));
    }

    public function cacheTtl(): int
    {
        return self::CACHE_TTL_SECONDS;
    }

    public function cacheTags(): array
    {
        return [DisplayArticleQuery::CACHE_TAG];
    }
}
