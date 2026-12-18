<?php

declare(strict_types=1);

namespace App\Domain\Gallery\Event;

use App\Domain\Gallery\ValueObject\CategoryId;
use App\Domain\Gallery\ValueObject\ImageId;
use App\Domain\SharedKernel\Event\DomainEventIdentityTrait;
use DateTimeImmutable;

/**
 * Image passée dans une autre catégorie : le compteur d'images des deux catégories change.
 */
final readonly class ImageMovedEvent implements ImageDomainEventInterface
{
    use DomainEventIdentityTrait;

    public function __construct(
        private ImageId $imageId,
        private CategoryId $previousCategoryId,
        private CategoryId $categoryId,
        private DateTimeImmutable $occurredOn,
    ) {
        $this->eventId = self::generateEventId();
    }

    public function getImageId(): ImageId
    {
        return $this->imageId;
    }

    public function getPreviousCategoryId(): CategoryId
    {
        return $this->previousCategoryId;
    }

    public function getCategoryId(): CategoryId
    {
        return $this->categoryId;
    }

    public function aggregateId(): string
    {
        return $this->imageId->toString();
    }

    public function occurredOn(): DateTimeImmutable
    {
        return $this->occurredOn;
    }

    public function eventName(): string
    {
        return 'community.gallery.image.moved';
    }
}
