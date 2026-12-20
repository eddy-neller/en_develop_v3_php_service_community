<?php

declare(strict_types=1);

namespace App\Domain\Forum\Event;

use App\Domain\Forum\ValueObject\PostId;

interface PostDomainEventInterface extends ForumDomainEventInterface
{
    public function getPostId(): PostId;
}
