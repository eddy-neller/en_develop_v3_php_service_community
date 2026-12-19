<?php

declare(strict_types=1);

namespace App\Application\News\UseCase\Query\DisplayListComment;

use App\Application\News\UseCase\Query\DisplayArticle\DisplayArticleQuery;
use App\Application\News\UseCase\Query\DisplayArticle\NewsReaderKey;
use App\Application\Shared\CQRS\Query\CacheableQueryInterface;

final readonly class DisplayListCommentQuery implements CacheableQueryInterface
{
    private const int CACHE_TTL_SECONDS = 3600;

    /**
     * @param string|null $viewerId           compte du lecteur : il lit aussi sous l'article en attente qu'il a écrit
     * @param bool        $includeUnpublished vrai pour un administrateur : il lit sous tous les articles
     */
    public function __construct(
        public string $articleId,
        public ?string $page = null,
        public ?string $itemsPerPage = null,
        public ?string $viewerId = null,
        public bool $includeUnpublished = false,
    ) {
    }

    /**
     * Le lecteur fait partie de la clé, pour la même raison que l'article : les commentaires d'un
     * article en attente n'existent que pour qui voit l'article.
     */
    public function cacheKey(): string
    {
        return 'news-comment-list-' . hash('sha256', serialize([
            'articleId' => $this->articleId,
            'page' => $this->page,
            'itemsPerPage' => $this->itemsPerPage,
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
