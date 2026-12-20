<?php

declare(strict_types=1);

namespace App\Domain\Forum\Event;

use App\Domain\Forum\ValueObject\CategoryId;

interface CategoryDomainEventInterface extends ForumDomainEventInterface
{
    public function getCategoryId(): CategoryId;
}
