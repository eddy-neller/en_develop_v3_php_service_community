<?php

declare(strict_types=1);

namespace App\Domain\News\Event;

use App\Domain\News\ValueObject\CommentId;

interface CommentDomainEventInterface extends NewsDomainEventInterface
{
    public function getCommentId(): CommentId;
}
