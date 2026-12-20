<?php

declare(strict_types=1);

namespace App\Domain\Forum\Event;

use App\Domain\Forum\ValueObject\TopicId;
use App\Domain\Forum\ValueObject\TopicModeration;
use App\Domain\SharedKernel\Event\DomainEventIdentityTrait;
use DateTimeImmutable;

/**
 * Sujet fermé, rouvert, épinglé ou désépinglé par un modérateur.
 */
final readonly class TopicModeratedEvent implements TopicDomainEventInterface
{
    use DomainEventIdentityTrait;

    public function __construct(
        private TopicId $topicId,
        private TopicModeration $moderation,
        private DateTimeImmutable $occurredOn,
    ) {
        $this->eventId = self::generateEventId();
    }

    public function getTopicId(): TopicId
    {
        return $this->topicId;
    }

    public function getModeration(): TopicModeration
    {
        return $this->moderation;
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
        return 'community.forum.topic.moderated';
    }
}
