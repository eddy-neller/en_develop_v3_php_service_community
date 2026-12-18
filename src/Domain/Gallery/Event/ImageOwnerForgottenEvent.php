<?php

declare(strict_types=1);

namespace App\Domain\Gallery\Event;

use App\Domain\Gallery\ValueObject\ImageId;
use App\Domain\SharedKernel\Event\DomainEventIdentityTrait;
use DateTimeImmutable;

/**
 * Le compte de l'auteur a été supprimé : l'image reste, sans auteur.
 */
final readonly class ImageOwnerForgottenEvent implements ImageDomainEventInterface
{
    use DomainEventIdentityTrait;

    public function __construct(
        private ImageId $imageId,
        private DateTimeImmutable $occurredOn,
    ) {
        $this->eventId = self::generateEventId();
    }

    public function getImageId(): ImageId
    {
        return $this->imageId;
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
        return 'community.gallery.image.owner_forgotten';
    }
}
