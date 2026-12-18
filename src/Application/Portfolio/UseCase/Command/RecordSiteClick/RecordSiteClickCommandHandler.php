<?php

declare(strict_types=1);

namespace App\Application\Portfolio\UseCase\Command\RecordSiteClick;

use App\Application\Portfolio\Port\SiteRepositoryInterface;
use App\Application\Shared\CQRS\Command\CommandHandlerInterface;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\Portfolio\Exception\SiteNotFoundException;
use App\Domain\Portfolio\Model\Site;
use App\Domain\Portfolio\ValueObject\SiteId;

/**
 * Un clic d'un visiteur sur le lien d'un site publié.
 *
 * L'agrégat enregistre le fait (`Site::recordClick()`), publié dans l'outbox comme tout fait du
 * contexte : le `CacheInvalidationMiddleware` purge alors la fiche et les listes, et le nouveau
 * compte se voit dès la relecture. Le compteur, lui, reste écrit par un `UPDATE … + 1` atomique et
 * non par `save()` : deux clics simultanés en comptent bien deux. Si cette requête ne touche aucune
 * ligne, le site a été dépublié entre la lecture et l'écriture : la transaction s'annule, et le
 * fait avec elle.
 *
 * Un clic coûte une lecture, une écriture et une ligne d'outbox ; le quota Kong par IP de la route
 * en borne le nombre.
 */
final readonly class RecordSiteClickCommandHandler implements CommandHandlerInterface
{
    public function __construct(
        private SiteRepositoryInterface $repository,
        private ClockInterface $clock,
        private TransactionalInterface $transactional,
        private DomainEventBusInterface $eventBus,
    ) {
    }

    public function handle(RecordSiteClickCommand $command): void
    {
        $siteId = SiteId::fromString($command->siteId);

        $this->transactional->transactional(function () use ($siteId): void {
            $site = $this->repository->findById($siteId);

            if (!$site instanceof Site) {
                throw new SiteNotFoundException();
            }

            $site->recordClick($this->clock->now());

            if (!$this->repository->incrementClickCount($siteId)) {
                throw new SiteNotFoundException();
            }

            $this->eventBus->publishAll($site->releaseEvents());
        });
    }
}
