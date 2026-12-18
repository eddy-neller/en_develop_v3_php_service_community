<?php

declare(strict_types=1);

namespace App\Domain\Jukebox\Event;

use App\Domain\Jukebox\ValueObject\CategoryId;
use App\Domain\SharedKernel\Event\DomainEventIdentityTrait;
use DateTimeImmutable;

/**
 * Catégorie placée sous un autre parent, ou remontée à la racine (`null`), avec toute sa branche.
 */
final readonly class CategoryMovedEvent implements CategoryDomainEventInterface
{
    use DomainEventIdentityTrait;

    public function __construct(
        private CategoryId $categoryId,
        private ?CategoryId $previousParentId,
        private ?CategoryId $parentId,
        private DateTimeImmutable $occurredOn,
    ) {
        $this->eventId = self::generateEventId();
    }

    public function getCategoryId(): CategoryId
    {
        return $this->categoryId;
    }

    public function getPreviousParentId(): ?CategoryId
    {
        return $this->previousParentId;
    }

    public function getParentId(): ?CategoryId
    {
        return $this->parentId;
    }

    public function aggregateId(): string
    {
        return $this->categoryId->toString();
    }

    public function occurredOn(): DateTimeImmutable
    {
        return $this->occurredOn;
    }

    public function eventName(): string
    {
        return 'community.jukebox.category.moved';
    }
}
