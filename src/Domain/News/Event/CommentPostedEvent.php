<?php

declare(strict_types=1);

namespace App\Domain\News\Event;

use App\Domain\News\ValueObject\CommentId;
use App\Domain\SharedKernel\Event\DomainEventIdentityTrait;
use DateTimeImmutable;

/**
 * Commentaire publié sous un article.
 */
final readonly class CommentPostedEvent implements CommentDomainEventInterface
{
    use DomainEventIdentityTrait;

    public function __construct(
        private CommentId $commentId,
        private DateTimeImmutable $occurredOn,
    ) {
        $this->eventId = self::generateEventId();
    }

    public function getCommentId(): CommentId
    {
        return $this->commentId;
    }

    public function aggregateId(): string
    {
        return $this->commentId->toString();
    }

    public function occurredOn(): DateTimeImmutable
    {
        return $this->occurredOn;
    }

    public function eventName(): string
    {
        return 'community.news.comment.posted';
    }
}
