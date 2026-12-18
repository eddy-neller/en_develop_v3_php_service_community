<?php

declare(strict_types=1);

namespace App\Domain\Gallery\Event;

use App\Domain\Gallery\ValueObject\CategoryId;

interface CategoryDomainEventInterface extends GalleryDomainEventInterface
{
    public function getCategoryId(): CategoryId;
}
