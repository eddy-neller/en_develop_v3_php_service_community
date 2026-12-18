<?php

declare(strict_types=1);

namespace App\Application\Gallery\UseCase\Command\ForgetGalleryImageOwner;

use App\Application\Gallery\Port\ImageRepositoryInterface;
use App\Application\Shared\CQRS\Command\CommandHandlerInterface;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\Gallery\ValueObject\ImageOwnerId;

/**
 * Réaction à la suppression d'un compte, déclenchée par un message du bus : ses images restent dans
 * la galerie, sans auteur, et ne sont plus retouchables que par l'administrateur. Toutes, ou aucune :
 * une seule transaction.
 *
 * Rejouée, elle ne trouve plus rien à cet auteur et ne change rien.
 */
final readonly class ForgetGalleryImageOwnerCommandHandler implements CommandHandlerInterface
{
    public function __construct(
        private ImageRepositoryInterface $images,
        private ClockInterface $clock,
        private TransactionalInterface $transactional,
        private DomainEventBusInterface $eventBus,
    ) {
    }

    public function handle(ForgetGalleryImageOwnerCommand $command): void
    {
        $ownerId = ImageOwnerId::fromString($command->userAccountId);

        $this->transactional->transactional(function () use ($ownerId): void {
            $now = $this->clock->now();

            foreach ($this->images->findByOwner($ownerId) as $image) {
                $image->forgetOwner($now);
                $this->images->save($image);
                $this->eventBus->publishAll($image->releaseEvents());
            }
        });
    }
}
