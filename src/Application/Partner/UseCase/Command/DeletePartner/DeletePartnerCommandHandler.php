<?php

declare(strict_types=1);

namespace App\Application\Partner\UseCase\Command\DeletePartner;

use App\Application\Partner\Port\PartnerImageStorageInterface;
use App\Application\Partner\Port\PartnerRepositoryInterface;
use App\Application\Shared\CQRS\Command\CommandHandlerInterface;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\Partner\Exception\PartnerNotFoundException;
use App\Domain\Partner\Model\Partner;
use App\Domain\Partner\ValueObject\PartnerId;

final readonly class DeletePartnerCommandHandler implements CommandHandlerInterface
{
    public function __construct(
        private PartnerRepositoryInterface $repository,
        private PartnerImageStorageInterface $imageStorage,
        private ClockInterface $clock,
        private TransactionalInterface $transactional,
        private DomainEventBusInterface $eventBus,
    ) {
    }

    public function handle(DeletePartnerCommand $command): void
    {
        $partnerId = PartnerId::fromString($command->partnerId);

        $imageName = $this->transactional->transactional(function () use ($partnerId): ?string {
            $partner = $this->repository->findByIdForUpdate($partnerId);

            if (!$partner instanceof Partner) {
                throw new PartnerNotFoundException();
            }

            $partner->delete($this->clock->now());

            $this->repository->delete($partner);
            $this->eventBus->publishAll($partner->releaseEvents());

            return $partner->getImageName();
        });

        // Après le commit seulement : une suppression annulée ne doit pas avoir perdu son image.
        if (null !== $imageName) {
            $this->imageStorage->remove($imageName);
        }
    }
}
