<?php

declare(strict_types=1);

namespace App\Domain\Member\Event;

use App\Domain\Member\ValueObject\UserAccountId;
use App\Domain\SharedKernel\Event\DomainEventInterface;

/**
 * Fait métier survenu sur un membre.
 */
interface MemberDomainEventInterface extends DomainEventInterface
{
    public function getUserAccountId(): UserAccountId;
}
