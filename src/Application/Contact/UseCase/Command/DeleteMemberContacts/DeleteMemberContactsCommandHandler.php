<?php

declare(strict_types=1);

namespace App\Application\Contact\UseCase\Command\DeleteMemberContacts;

use App\Application\Contact\Port\ContactRepositoryInterface;
use App\Application\Shared\CQRS\Command\CommandHandlerInterface;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\Contact\ValueObject\MemberId;

/**
 * Réaction à la suppression d'un compte, déclenchée par un message du bus : toutes ses demandes,
 * envoyées ou reçues, et tous ses contacts disparaissent. Un contact n'a pas de sens sans ses deux
 * membres, contrairement à un message ou un article, qui restent sans auteur.
 * Toutes, ou aucune : une seule transaction.
 *
 * Rejouée, elle ne trouve plus rien à ce compte et ne change rien.
 */
final readonly class DeleteMemberContactsCommandHandler implements CommandHandlerInterface
{
    public function __construct(
        private ContactRepositoryInterface $repository,
        private ClockInterface $clock,
        private TransactionalInterface $transactional,
        private DomainEventBusInterface $eventBus,
    ) {
    }

    public function handle(DeleteMemberContactsCommand $command): void
    {
        $memberId = MemberId::fromString($command->userAccountId);

        $this->transactional->transactional(function () use ($memberId): void {
            $now = $this->clock->now();

            foreach ($this->repository->findInvolving($memberId) as $contact) {
                $contact->delete($now);
                $this->repository->delete($contact);
                $this->eventBus->publishAll($contact->releaseEvents());
            }
        });
    }
}
