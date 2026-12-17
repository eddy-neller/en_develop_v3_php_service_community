<?php

declare(strict_types=1);

namespace App\Application\Partner\UseCase\Command\ForgetPartnerOwner;

use App\Application\Partner\Port\PartnerRepositoryInterface;
use App\Application\Shared\CQRS\Command\CommandHandlerInterface;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\Partner\ValueObject\PartnerOwnerId;

/**
 * Réaction à la suppression d'un compte, déclenchée par un message du bus : ses partenaires
 * restent, publiés ou en attente, mais sans propriétaire. Tous, ou aucun : une seule transaction.
 *
 * Rejouée, elle ne trouve plus rien à ce propriétaire et ne change rien.
 */
final readonly class ForgetPartnerOwnerCommandHandler implements CommandHandlerInterface
{
    public function __construct(
        private PartnerRepositoryInterface $repository,
        private ClockInterface $clock,
        private TransactionalInterface $transactional,
        private DomainEventBusInterface $eventBus,
    ) {
    }

    public function handle(ForgetPartnerOwnerCommand $command): void
    {
        $ownerId = PartnerOwnerId::fromString($command->userAccountId);

        $this->transactional->transactional(function () use ($ownerId): void {
            $now = $this->clock->now();

            foreach ($this->repository->findByOwner($ownerId) as $partner) {
                $partner->forgetOwner($now);
                $this->repository->save($partner);
                $this->eventBus->publishAll($partner->releaseEvents());
            }
        });
    }
}
