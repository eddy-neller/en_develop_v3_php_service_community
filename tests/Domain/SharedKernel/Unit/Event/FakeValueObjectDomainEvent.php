<?php

declare(strict_types=1);

namespace App\Tests\Domain\SharedKernel\Unit\Event;

use App\Domain\SharedKernel\Event\DomainEventIdentityTrait;
use App\Domain\SharedKernel\Event\DomainEventInterface;
use App\Domain\SharedKernel\ValueObject\Slug;
use App\Domain\SharedKernel\ValueObject\Uuid;
use DateTimeImmutable;

/**
 * Événement de test porteur de Value Objects : exerce leur passage par la sérialisation du
 * transport sans dépendre d'un bounded context.
 */
final readonly class FakeValueObjectDomainEvent implements DomainEventInterface
{
    use DomainEventIdentityTrait;

    public function __construct(
        private Uuid $aggregate,
        private Slug $slug,
        private DateTimeImmutable $occurredOn,
    ) {
        $this->eventId = self::generateEventId();
    }

    public function getSlug(): Slug
    {
        return $this->slug;
    }

    public function aggregateId(): string
    {
        return $this->aggregate->toString();
    }

    public function occurredOn(): DateTimeImmutable
    {
        return $this->occurredOn;
    }

    public function eventName(): string
    {
        return 'shared_kernel.fake_value_object';
    }
}
