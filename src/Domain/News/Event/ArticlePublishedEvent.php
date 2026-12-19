<?php

declare(strict_types=1);

namespace App\Domain\News\Event;

use App\Domain\News\ValueObject\ArticleId;
use App\Domain\SharedKernel\Event\DomainEventIdentityTrait;
use DateTimeImmutable;

/**
 * Article publié : il paraît pour tous.
 */
final readonly class ArticlePublishedEvent implements ArticleDomainEventInterface
{
    use DomainEventIdentityTrait;

    public function __construct(
        private ArticleId $articleId,
        private DateTimeImmutable $occurredOn,
    ) {
        $this->eventId = self::generateEventId();
    }

    public function getArticleId(): ArticleId
    {
        return $this->articleId;
    }

    public function aggregateId(): string
    {
        return $this->articleId->toString();
    }

    public function occurredOn(): DateTimeImmutable
    {
        return $this->occurredOn;
    }

    public function eventName(): string
    {
        return 'community.news.article.published';
    }
}
