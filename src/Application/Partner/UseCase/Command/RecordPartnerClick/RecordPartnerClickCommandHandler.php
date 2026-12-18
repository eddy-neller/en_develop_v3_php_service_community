<?php

declare(strict_types=1);

namespace App\Application\Partner\UseCase\Command\RecordPartnerClick;

use App\Application\Partner\Port\PartnerRepositoryInterface;
use App\Application\Shared\CQRS\Command\CommandHandlerInterface;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\Partner\Exception\PartnerNotFoundException;
use App\Domain\Partner\Model\Partner;
use App\Domain\Partner\ValueObject\PartnerId;

/**
 * Un clic d'un visiteur sur le lien d'un partenaire publié.
 *
 * L'agrégat enregistre le fait (`Partner::recordClick()`), publié dans l'outbox comme tout fait du
 * contexte : le `CacheInvalidationMiddleware` purge alors la fiche et les listes, et le nouveau
 * compte se voit dès la relecture. Le compteur, lui, reste écrit par un `UPDATE … + 1` atomique et
 * non par `save()` : deux clics simultanés en comptent bien deux. Si cette requête ne touche aucune
 * ligne, le partenaire a été dépublié entre la lecture et l'écriture : la transaction s'annule, et
 * le fait avec elle.
 *
 * Un clic coûte une lecture, une écriture et une ligne d'outbox ; le quota Kong par IP de la route
 * en borne le nombre.
 */
final readonly class RecordPartnerClickCommandHandler implements CommandHandlerInterface
{
    public function __construct(
        private PartnerRepositoryInterface $repository,
        private ClockInterface $clock,
        private TransactionalInterface $transactional,
        private DomainEventBusInterface $eventBus,
    ) {
    }

    public function handle(RecordPartnerClickCommand $command): void
    {
        $partnerId = PartnerId::fromString($command->partnerId);

        $this->transactional->transactional(function () use ($partnerId): void {
            $partner = $this->repository->findById($partnerId);

            if (!$partner instanceof Partner) {
                throw new PartnerNotFoundException();
            }

            $partner->recordClick($this->clock->now());

            if (!$this->repository->incrementClickCount($partnerId)) {
                throw new PartnerNotFoundException();
            }

            $this->eventBus->publishAll($partner->releaseEvents());
        });
    }
}
