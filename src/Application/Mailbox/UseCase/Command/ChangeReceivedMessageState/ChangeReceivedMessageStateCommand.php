<?php

declare(strict_types=1);

namespace App\Application\Mailbox\UseCase\Command\ChangeReceivedMessageState;

use App\Application\Shared\CQRS\Command\CommandInterface;

final readonly class ChangeReceivedMessageStateCommand implements CommandInterface
{
    /**
     * @param string $memberId compte du membre qui agit (le `sub` du JWT)
     * @param string $state    `unread`, `read`, `archived` ou `deleted`
     */
    public function __construct(
        public string $receivedMessageId,
        public string $memberId,
        public string $state,
    ) {
    }
}
