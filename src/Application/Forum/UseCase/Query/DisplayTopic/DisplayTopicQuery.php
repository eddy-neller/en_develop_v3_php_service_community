<?php

declare(strict_types=1);

namespace App\Application\Forum\UseCase\Query\DisplayTopic;

use App\Application\Shared\CQRS\Query\CacheableQueryInterface;

final readonly class DisplayTopicQuery implements CacheableQueryInterface
{
    /**
     * Les sujets et les messages sous un tag : tout fait du forum le purge, une vue de sujet comprise
     * (son compteur paraît dans la vue et dans les listes).
     */
    public const string CACHE_TAG = 'forum-topics';

    private const int CACHE_TTL_SECONDS = 3600;

    public function __construct(
        public string $topicId,
    ) {
    }

    public function cacheKey(): string
    {
        return 'forum-topic-item-' . $this->topicId;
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
