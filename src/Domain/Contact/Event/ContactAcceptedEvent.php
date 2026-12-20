<?php

declare(strict_types=1);

namespace App\Domain\Contact\Event;

use App\Domain\Contact\ValueObject\ContactId;
use App\Domain\SharedKernel\Event\DomainEventIdentityTrait;
use DateTimeImmutable;

/**
 * Le destinataire a accepté la demande : les deux membres sont en contact.
 */
final readonly class ContactAcceptedEvent implements ContactDomainEventInterface
{
    use DomainEventIdentityTrait;

    public function __construct(
        private ContactId $contactId,
        private DateTimeImmutable $occurredOn,
    ) {
        $this->eventId = self::generateEventId();
    }

    public function getContactId(): ContactId
    {
        return $this->contactId;
    }

    public function aggregateId(): string
    {
        return $this->contactId->toString();
    }

    public function occurredOn(): DateTimeImmutable
    {
        return $this->occurredOn;
    }

    public function eventName(): string
    {
        return 'community.contact.accepted';
    }
}
