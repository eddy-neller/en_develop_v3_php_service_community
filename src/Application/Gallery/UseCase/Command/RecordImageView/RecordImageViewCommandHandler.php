<?php

declare(strict_types=1);

namespace App\Application\Gallery\UseCase\Command\RecordImageView;

use App\Application\Gallery\Port\ImageRepositoryInterface;
use App\Application\Shared\CQRS\Command\CommandHandlerInterface;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\Gallery\Exception\ImageNotFoundException;
use App\Domain\Gallery\Model\Image;
use App\Domain\Gallery\ValueObject\ImageId;

/**
 * Une vue d'image par un visiteur.
 *
 * L'agrégat enregistre le fait (`Image::recordView()`), publié dans l'outbox comme tout fait de la
 * galerie : le `CacheInvalidationMiddleware` purge alors le tag `gallery`, et le nouveau compte se
 * voit dès la relecture. Ce tag couvre toute la galerie : chaque vue vide donc le cache de toutes
 * ses catégories et images. Le compteur, lui, reste écrit par un `UPDATE … + 1` atomique et non par
 * `save()` : deux vues simultanées en comptent bien deux. Si cette requête ne touche aucune ligne,
 * l'image a été supprimée entre la lecture et l'écriture : la transaction s'annule, et le fait avec
 * elle.
 *
 * Une vue coûte une lecture, une écriture et une ligne d'outbox ; le quota Kong par IP de la route
 * en borne le nombre.
 */
final readonly class RecordImageViewCommandHandler implements CommandHandlerInterface
{
    public function __construct(
        private ImageRepositoryInterface $images,
        private ClockInterface $clock,
        private TransactionalInterface $transactional,
        private DomainEventBusInterface $eventBus,
    ) {
    }

    public function handle(RecordImageViewCommand $command): void
    {
        $imageId = ImageId::fromString($command->imageId);

        $this->transactional->transactional(function () use ($imageId): void {
            $image = $this->images->findById($imageId);

            if (!$image instanceof Image) {
                throw new ImageNotFoundException();
            }

            $image->recordView($this->clock->now());

            if (!$this->images->incrementViewCount($imageId)) {
                throw new ImageNotFoundException();
            }

            $this->eventBus->publishAll($image->releaseEvents());
        });
    }
}
