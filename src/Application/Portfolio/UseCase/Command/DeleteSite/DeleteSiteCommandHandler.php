<?php

declare(strict_types=1);

namespace App\Application\Portfolio\UseCase\Command\DeleteSite;

use App\Application\Portfolio\Port\SiteImageStorageInterface;
use App\Application\Portfolio\Port\SiteRepositoryInterface;
use App\Application\Shared\CQRS\Command\CommandHandlerInterface;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\Portfolio\Exception\SiteNotFoundException;
use App\Domain\Portfolio\Model\Site;
use App\Domain\Portfolio\ValueObject\SiteId;

final readonly class DeleteSiteCommandHandler implements CommandHandlerInterface
{
    public function __construct(
        private SiteRepositoryInterface $repository,
        private SiteImageStorageInterface $imageStorage,
        private ClockInterface $clock,
        private TransactionalInterface $transactional,
        private DomainEventBusInterface $eventBus,
    ) {
    }

    public function handle(DeleteSiteCommand $command): void
    {
        $siteId = SiteId::fromString($command->siteId);

        $imageName = $this->transactional->transactional(function () use ($siteId): ?string {
            $site = $this->repository->findByIdForUpdate($siteId);

            if (!$site instanceof Site) {
                throw new SiteNotFoundException();
            }

            $site->delete($this->clock->now());

            $this->repository->delete($site);
            $this->eventBus->publishAll($site->releaseEvents());

            return $site->getImageName();
        });

        // Après le commit seulement : une suppression annulée ne doit pas avoir perdu son image.
        if (null !== $imageName) {
            $this->imageStorage->remove($imageName);
        }
    }
}
