<?php

declare(strict_types=1);

namespace App\Application\News\UseCase\Query\DisplayArticle;

use App\Application\Shared\CQRS\Query\CacheableQueryInterface;

final readonly class DisplayArticleQuery implements CacheableQueryInterface
{
    /**
     * Toutes les lectures des actualités sous un seul tag : un commentaire change le compteur de
     * son article dans toutes les listes, un auteur renommé change toutes les pages où il paraît.
     */
    public const string CACHE_TAG = 'news';

    private const int CACHE_TTL_SECONDS = 3600;

    /**
     * @param string|null $viewerId           compte du lecteur : il voit aussi l'article en attente qu'il a écrit
     * @param bool        $includeUnpublished vrai pour un administrateur : il les voit tous
     */
    public function __construct(
        public string $articleId,
        public ?string $viewerId = null,
        public bool $includeUnpublished = false,
    ) {
    }

    /**
     * Le lecteur fait partie de la clé : sans lui, un article en attente lu par un administrateur
     * ou par son auteur serait servi depuis le cache au visiteur suivant. Les administrateurs voient
     * tous la même chose, ils partagent donc leur entrée.
     */
    public function cacheKey(): string
    {
        return 'news-article-item-' . $this->articleId . '-' . NewsReaderKey::of($this->viewerId, $this->includeUnpublished);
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
