<?php

declare(strict_types=1);

namespace App\Application\Mailbox\UseCase\Command\ChangeReceivedMessageState;

use App\Application\Mailbox\Port\MailboxMemberDirectoryInterface;
use App\Application\Mailbox\Port\MessageRepositoryInterface;
use App\Application\Mailbox\Port\ReceivedMessageRepositoryInterface;
use App\Application\Mailbox\ReadModel\ReceivedMessageItem;
use App\Application\Shared\CQRS\Command\CommandHandlerInterface;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\Mailbox\Exception\InvalidReceivedMessageStateException;
use App\Domain\Mailbox\Exception\MessageNotFoundException;
use App\Domain\Mailbox\Model\ReceivedMessage;
use App\Domain\Mailbox\ValueObject\MemberId;
use App\Domain\Mailbox\ValueObject\ReceivedMessageId;
use App\Domain\Mailbox\ValueObject\ReceivedMessageState;

/**
 * La copie est relue sous verrou : deux changements simultanés se suivent au lieu de s'écraser.
 */
final readonly class ChangeReceivedMessageStateCommandHandler implements CommandHandlerInterface
{
    public function __construct(
        private ReceivedMessageRepositoryInterface $copies,
        private MessageRepositoryInterface $messages,
        private MailboxMemberDirectoryInterface $members,
        private ClockInterface $clock,
        private TransactionalInterface $transactional,
        private DomainEventBusInterface $eventBus,
    ) {
    }

    public function handle(ChangeReceivedMessageStateCommand $command): ReceivedMessageItem
    {
        $copyId = ReceivedMessageId::fromString($command->receivedMessageId);
        $memberId = MemberId::fromString($command->memberId);
        $state = ReceivedMessageState::tryFrom($command->state) ?? throw InvalidReceivedMessageStateException::forValue($command->state);

        $copy = $this->transactional->transactional(function () use ($copyId, $memberId, $state): ReceivedMessage {
            $copy = $this->copies->findByIdForUpdate($copyId) ?? throw new MessageNotFoundException();
            $copy->changeState($memberId, $state, $this->clock->now());

            $this->copies->save($copy);
            $this->eventBus->publishAll($copy->releaseEvents());

            return $copy;
        });

        $message = $this->messages->findById($copy->getMessageId()) ?? throw new MessageNotFoundException();
        $senderId = $message->getSenderId();

        return ReceivedMessageItem::fromCopy($copy, $message, $senderId instanceof MemberId ? $this->members->findByIds([$senderId]) : []);
    }
}
