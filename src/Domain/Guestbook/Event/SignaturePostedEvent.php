<?php

declare(strict_types=1);

namespace App\Domain\Guestbook\Event;

use App\Domain\Guestbook\ValueObject\SignatureId;
use App\Domain\SharedKernel\Event\DomainEventIdentityTrait;
use DateTimeImmutable;

/**
 * Signature déposée dans le livre d'or.
 *
 * Ne transporte que l'identifiant : aucun consommateur n'a besoin du nom libre de l'auteur.
 */
final readonly class SignaturePostedEvent implements GuestbookDomainEventInterface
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
        return 'community.guestbook.signature.posted';
    }
}
