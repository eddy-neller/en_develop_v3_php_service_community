<?php

declare(strict_types=1);

namespace App\Application\Forum\UseCase\Query\DisplayPost;

use App\Application\Forum\UseCase\Query\DisplayTopic\DisplayTopicQuery;
use App\Application\Shared\CQRS\Query\CacheableQueryInterface;

final readonly class DisplayPostQuery implements CacheableQueryInterface
{
    private const int CACHE_TTL_SECONDS = 3600;

    public function __construct(
        public string $postId,
    ) {
    }

    public function cacheKey(): string
    {
        return 'forum-post-item-' . $this->postId;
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
