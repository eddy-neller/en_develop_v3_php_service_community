<?php

declare(strict_types=1);

namespace App\Application\Forum\UseCase\Query\DisplayListPost;

use App\Application\Forum\UseCase\Query\DisplayTopic\DisplayTopicQuery;
use App\Application\Shared\CQRS\Query\CacheableQueryInterface;

final readonly class DisplayListPostQuery implements CacheableQueryInterface
{
    private const int CACHE_TTL_SECONDS = 3600;

    public function __construct(
        public string $topicId,
        public ?string $page = null,
        public ?string $itemsPerPage = null,
    ) {
    }

    public function cacheKey(): string
    {
        return 'forum-post-list-' . hash('sha256', serialize([
            'topicId' => $this->topicId,
            'page' => $this->page,
            'itemsPerPage' => $this->itemsPerPage,
        ]));
    }

    public function cacheTtl(): int
    {
        return self::CACHE_TTL_SECONDS;
    }

    public function cacheTags(): array
    {
        return [DisplayTopicQuery::CACHE_TAG];
    }
}
