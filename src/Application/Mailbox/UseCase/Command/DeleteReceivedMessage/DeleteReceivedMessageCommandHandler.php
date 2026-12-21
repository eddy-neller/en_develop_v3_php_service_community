<?php

declare(strict_types=1);

namespace App\Application\Mailbox\UseCase\Command\DeleteReceivedMessage;

use App\Application\Mailbox\Port\MessageRepositoryInterface;
use App\Application\Mailbox\Port\ReceivedMessageRepositoryInterface;
use App\Application\Shared\CQRS\Command\CommandHandlerInterface;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\Mailbox\Exception\MessageNotFoundException;
use App\Domain\Mailbox\ValueObject\MemberId;
use App\Domain\Mailbox\ValueObject\ReceivedMessageId;

/**
 * La copie quitte la boîte de son destinataire. Le message reste pour son auteur et les autres
 * destinataires ; il ne part que si plus personne ne peut le lire (`deleteIfOrphan()`).
 */
final readonly class DeleteReceivedMessageCommandHandler implements CommandHandlerInterface
{
    public function __construct(
        private ReceivedMessageRepositoryInterface $copies,
        private MessageRepositoryInterface $messages,
        private ClockInterface $clock,
        private TransactionalInterface $transactional,
        private DomainEventBusInterface $eventBus,
    ) {
    }

    public function handle(DeleteReceivedMessageCommand $command): void
    {
        $copyId = ReceivedMessageId::fromString($command->receivedMessageId);
        $memberId = MemberId::fromString($command->memberId);

        $this->transactional->transactional(function () use ($copyId, $memberId): void {
            $copy = $this->copies->findByIdForUpdate($copyId) ?? throw new MessageNotFoundException();
            $copy->assertReceivedBy($memberId);
            $copy->delete($this->clock->now());

            $this->copies->delete($copy);
            $this->messages->deleteIfOrphan($copy->getMessageId());
            $this->eventBus->publishAll($copy->releaseEvents());
        });
    }
}
