<?php

declare(strict_types=1);

namespace App\Application\Mailbox\UseCase\Command\SendMessage;

use App\Application\Shared\CQRS\Command\CommandInterface;

final readonly class SendMessageCommand implements CommandInterface
{
    /**
     * @param string       $senderId     compte de l'auteur (le `sub` du JWT)
     * @param list<string> $recipientIds comptes des destinataires
     */
    public function __construct(
        public string $senderId,
        public array $recipientIds,
        public string $subject,
        public string $body,
    ) {
    }
}
