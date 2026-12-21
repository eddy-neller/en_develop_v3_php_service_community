<?php

declare(strict_types=1);

namespace App\Application\Mailbox\UseCase\Command\DeleteReceivedMessage;

use App\Application\Shared\CQRS\Command\CommandInterface;

final readonly class DeleteReceivedMessageCommand implements CommandInterface
{
    /**
     * @param string $memberId compte du membre qui agit (le `sub` du JWT)
     */
    public function __construct(
        public string $receivedMessageId,
        public string $memberId,
    ) {
    }
}
