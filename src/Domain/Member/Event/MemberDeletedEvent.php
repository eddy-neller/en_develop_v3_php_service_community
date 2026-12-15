<?php

declare(strict_types=1);

namespace App\Domain\Member\Event;

use App\Domain\Member\ValueObject\UserAccountId;
use App\Domain\SharedKernel\Event\DomainEventIdentityTrait;
use DateTimeImmutable;

/**
 * Le compte du membre a été supprimé chez `service_identity` : le membre est devenu une pierre tombale.
 */
final readonly class MemberDeletedEvent implements MemberDomainEventInterface
{
    use DomainEventIdentityTrait;

    public function __construct(
        private UserAccountId $userAccountId,
        private DateTimeImmutable $occurredOn,
    ) {
        $this->eventId = self::generateEventId();
    }

    public function getUserAccountId(): UserAccountId
    {
        return $this->userAccountId;
    }

    public function aggregateId(): string
    {
        return $this->userAccountId->toString();
    }

    public function occurredOn(): DateTimeImmutable
    {
        return $this->occurredOn;
    }

    public function eventName(): string
    {
        return 'community.member.deleted';
    }
}
