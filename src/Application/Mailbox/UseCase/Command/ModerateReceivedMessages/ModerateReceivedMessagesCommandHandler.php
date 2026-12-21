<?php

declare(strict_types=1);

namespace App\Application\Mailbox\UseCase\Command\ModerateReceivedMessages;

use App\Application\Mailbox\Port\ReceivedMessageRepositoryInterface;
use App\Application\Mailbox\ReadModel\ModerationResult;
use App\Application\Shared\CQRS\Command\CommandHandlerInterface;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\Mailbox\Exception\InvalidReceivedMessageStateException;
use App\Domain\Mailbox\Exception\MessageNotFoundException;
use App\Domain\Mailbox\ValueObject\MemberId;
use App\Domain\Mailbox\ValueObject\ReceivedMessageBatch;
use App\Domain\Mailbox\ValueObject\ReceivedMessageId;
use App\Domain\Mailbox\ValueObject\ReceivedMessageState;

/**
 * Tout le lot, ou rien : une copie inconnue, ou d'une autre boîte, refuse le lot entier (404), comme
 * la modération en lot du forum. L'API en_develop_v2 traitait déjà le lot dans une transaction.
 */
final readonly class ModerateReceivedMessagesCommandHandler implements CommandHandlerInterface
{
    public function __construct(
        private ReceivedMessageRepositoryInterface $copies,
        private ClockInterface $clock,
        private TransactionalInterface $transactional,
        private DomainEventBusInterface $eventBus,
    ) {
    }

    public function handle(ModerateReceivedMessagesCommand $command): ModerationResult
    {
        $memberId = MemberId::fromString($command->memberId);
        $state = ReceivedMessageState::tryFrom($command->state) ?? throw InvalidReceivedMessageStateException::forValue($command->state);
        $batch = ReceivedMessageBatch::of(array_map(ReceivedMessageId::fromString(...), array_values($command->receivedMessageIds)));

        $this->transactional->transactional(function () use ($memberId, $state, $batch): void {
            $now = $this->clock->now();
            $copies = $this->copies->findByIdsForUpdate($batch->ids());

            foreach ($batch->ids() as $id) {
                $copy = $copies[$id->toString()] ?? throw new MessageNotFoundException();
                $copy->changeState($memberId, $state, $now);
                $this->copies->save($copy);
                $this->eventBus->publishAll($copy->releaseEvents());
            }
        });

        return new ModerationResult(count($batch->ids()), $batch->toStrings());
    }
}
