<?php

declare(strict_types=1);

namespace App\Domain\Forum\Event;

use App\Domain\Forum\ValueObject\CategoryId;
use App\Domain\Forum\ValueObject\TopicId;
use App\Domain\SharedKernel\Event\DomainEventIdentityTrait;
use DateTimeImmutable;

/**
 * Sujet déplacé par un modérateur dans une autre catégorie.
 */
final readonly class TopicMovedEvent implements TopicDomainEventInterface
{
    use DomainEventIdentityTrait;

    public function __construct(
        private TopicId $topicId,
        private CategoryId $previousCategoryId,
        private CategoryId $categoryId,
        private DateTimeImmutable $occurredOn,
    ) {
        $this->eventId = self::generateEventId();
    }

    public function getTopicId(): TopicId
    {
        return $this->topicId;
    }

    public function getPreviousCategoryId(): CategoryId
    {
        return $this->previousCategoryId;
    }

    public function getCategoryId(): CategoryId
    {
        return $this->categoryId;
    }

    public function aggregateId(): string
    {
        return $this->topicId->toString();
    }

    public function occurredOn(): DateTimeImmutable
    {
        return $this->occurredOn;
    }

    public function eventName(): string
    {
        return 'community.forum.topic.moved';
    }
}
