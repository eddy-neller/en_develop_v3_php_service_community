<?php

declare(strict_types=1);

namespace App\Domain\Gallery\Event;

use App\Domain\Gallery\ValueObject\ImageId;

interface ImageDomainEventInterface extends GalleryDomainEventInterface
{
    public function getImageId(): ImageId;
}
