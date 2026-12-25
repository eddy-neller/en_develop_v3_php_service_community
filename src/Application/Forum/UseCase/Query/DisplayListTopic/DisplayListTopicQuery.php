<?php

declare(strict_types=1);

namespace App\Application\Forum\UseCase\Query\DisplayListTopic;

use App\Application\Forum\UseCase\Query\DisplayTopic\DisplayTopicQuery;
use App\Application\Shared\CQRS\Query\CacheableQueryInterface;

final readonly class DisplayListTopicQuery implements CacheableQueryInterface
{
    private const int CACHE_TTL_SECONDS = 3600;

    /**
     * @param string|null $categoryId           les sujets rangés directement dans la catégorie ; `null` : tout le forum, le fil « derniers sujets »
     * @param bool|null   $pinned               `null` : épinglés ou non
     * @param bool|null   $closed               `null` : fermés ou non
     * @param bool        $includeSubcategories avec les sujets des sous-catégories de `$categoryId`
     * @param string|null $search               dans le titre et le pseudo de l'auteur, sans casse ni accents obligatoires
     */
    public function __construct(
        public ?string $page = null,
        public ?string $itemsPerPage = null,
        public ?string $categoryId = null,
        public ?bool $pinned = null,
        public ?bool $closed = null,
        public bool $includeSubcategories = false,
        public ?string $search = null,
    ) {
    }

    public function cacheKey(): string
    {
        return 'forum-topic-list-' . hash('sha256', serialize([
            'page' => $this->page,
            'itemsPerPage' => $this->itemsPerPage,
            'categoryId' => $this->categoryId,
            'pinned' => $this->pinned,
            'closed' => $this->closed,
            'includeSubcategories' => $this->includeSubcategories,
            'search' => $this->search,
        ]));
    }

    public function cacheTtl(): int
    {
        return self::CACHE_TTL_SECONDS;
    }

    /**
     * Le tag des sujets seul : une catégorie déplacée change les sous-catégories d'une racine, donc
     * ses sujets, mais tout fait d'une catégorie purge aussi ce tag.
     */
    public function cacheTags(): array
    {
        return [DisplayTopicQuery::CACHE_TAG];
    }
}
