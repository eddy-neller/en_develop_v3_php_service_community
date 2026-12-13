<?php

declare(strict_types=1);

namespace App\Domain\Guestbook\Event;

use App\Domain\Guestbook\ValueObject\SignatureId;
use App\Domain\SharedKernel\Event\DomainEventIdentityTrait;
use DateTimeImmutable;

/**
 * Signature corrigée par un modérateur (auteur, message, ou les deux).
 *
 * Ne transporte que l'identifiant : aucun consommateur n'a besoin du nom libre de l'auteur.
 */
final readonly class SignatureModeratedEvent implements GuestbookDomainEventInterface
{
    use DomainEventIdentityTrait;

    public function __construct(
        private SignatureId $signatureId,
        private DateTimeImmutable $occurredOn,
    ) {
        $this->eventId = self::generateEventId();
    }

    public function getSignatureId(): SignatureId
    {
        return $this->signatureId;
    }

    public function aggregateId(): string
    {
        return $this->signatureId->toString();
    }

    public function occurredOn(): DateTimeImmutable
    {
        return $this->occurredOn;
    }

    public function eventName(): string
    {
        return 'community.guestbook.signature.moderated';
    }
}
