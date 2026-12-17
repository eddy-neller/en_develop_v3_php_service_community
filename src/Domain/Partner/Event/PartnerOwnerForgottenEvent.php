<?php

declare(strict_types=1);

namespace App\Domain\Partner\Event;

use App\Domain\Partner\ValueObject\PartnerId;
use App\Domain\SharedKernel\Event\DomainEventIdentityTrait;
use DateTimeImmutable;

/**
 * Le compte qui avait proposé le partenaire a disparu : le partenaire reste, sans propriétaire.
 */
final readonly class PartnerOwnerForgottenEvent implements PartnerDomainEventInterface
{
    use DomainEventIdentityTrait;

    public function __construct(
        private PartnerId $partnerId,
        private DateTimeImmutable $occurredOn,
    ) {
        $this->eventId = self::generateEventId();
    }

    public function getPartnerId(): PartnerId
    {
        return $this->partnerId;
    }

    public function aggregateId(): string
    {
        return $this->partnerId->toString();
    }

    public function occurredOn(): DateTimeImmutable
    {
        return $this->occurredOn;
    }

    public function eventName(): string
    {
        return 'community.partner.owner_forgotten';
    }
}
