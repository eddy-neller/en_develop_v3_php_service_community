<?php

declare(strict_types=1);

namespace App\Domain\Forum\Event;

use App\Domain\Forum\ValueObject\TopicId;

interface TopicDomainEventInterface extends ForumDomainEventInterface
{
    public function getTopicId(): TopicId;
}
