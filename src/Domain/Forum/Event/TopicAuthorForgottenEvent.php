<?php

declare(strict_types=1);

namespace App\Domain\Forum\Event;

use App\Domain\Forum\ValueObject\TopicId;
use App\Domain\SharedKernel\Event\DomainEventIdentityTrait;
use DateTimeImmutable;

/**
 * Le compte de l'auteur a été supprimé : le sujet reste, anonyme.
 */
final readonly class TopicAuthorForgottenEvent implements TopicDomainEventInterface
{
    use DomainEventIdentityTrait;

    public function __construct(
        private TopicId $topicId,
        private DateTimeImmutable $occurredOn,
    ) {
        $this->eventId = self::generateEventId();
    }

    public function getTopicId(): TopicId
    {
        return $this->topicId;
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
        return 'community.forum.topic.author_forgotten';
    }
}
