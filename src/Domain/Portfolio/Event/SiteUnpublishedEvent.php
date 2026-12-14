<?php

declare(strict_types=1);

namespace App\Domain\Portfolio\Event;

use App\Domain\Portfolio\ValueObject\SiteId;
use App\Domain\SharedKernel\Event\DomainEventIdentityTrait;
use DateTimeImmutable;

/**
 * Site retiré de la vue des visiteurs, sans être supprimé.
 */
final readonly class SiteUnpublishedEvent implements PortfolioDomainEventInterface
{
    use DomainEventIdentityTrait;

    public function __construct(
        private SiteId $siteId,
        private DateTimeImmutable $occurredOn,
    ) {
        $this->eventId = self::generateEventId();
    }

    public function getSiteId(): SiteId
    {
        return $this->siteId;
    }

    public function aggregateId(): string
    {
        return $this->siteId->toString();
    }

    public function occurredOn(): DateTimeImmutable
    {
        return $this->occurredOn;
    }

    public function eventName(): string
    {
        return 'community.portfolio.site.unpublished';
    }
}
