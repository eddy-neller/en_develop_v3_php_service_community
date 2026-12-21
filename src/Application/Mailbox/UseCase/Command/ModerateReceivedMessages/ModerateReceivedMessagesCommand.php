<?php

declare(strict_types=1);

namespace App\Application\Mailbox\UseCase\Command\ModerateReceivedMessages;

use App\Application\Shared\CQRS\Command\CommandInterface;

final readonly class ModerateReceivedMessagesCommand implements CommandInterface
{
    /**
     * @param string       $memberId           compte du membre qui agit (le `sub` du JWT)
     * @param list<string> $receivedMessageIds copies de sa boîte, trente au plus
     * @param string       $state              `unread`, `read`, `archived` ou `deleted`
     */
    public function __construct(
        public string $memberId,
        public array $receivedMessageIds,
        public string $state,
    ) {
    }
}
