<?php

declare(strict_types=1);

namespace App\Domain\Jukebox\Event;

use App\Domain\Jukebox\ValueObject\CategoryId;

interface CategoryDomainEventInterface extends JukeboxDomainEventInterface
{
    public function getCategoryId(): CategoryId;
}
