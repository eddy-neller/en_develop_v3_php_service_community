<?php

declare(strict_types=1);

namespace App\Domain\Forum\Event;

use App\Domain\Forum\ValueObject\PostId;
use App\Domain\SharedKernel\Event\DomainEventIdentityTrait;
use DateTimeImmutable;

/**
 * Le compte de l'auteur a été supprimé : le message reste, anonyme.
 */
final readonly class PostAuthorForgottenEvent implements PostDomainEventInterface
{
    use DomainEventIdentityTrait;

    public function __construct(
        private PostId $postId,
        private DateTimeImmutable $occurredOn,
    ) {
        $this->eventId = self::generateEventId();
    }

    public function getPostId(): PostId
    {
        return $this->postId;
    }

    public function aggregateId(): string
    {
        return $this->postId->toString();
    }

    public function occurredOn(): DateTimeImmutable
    {
        return $this->occurredOn;
    }

    public function eventName(): string
    {
        return 'community.forum.post.author_forgotten';
    }
}
