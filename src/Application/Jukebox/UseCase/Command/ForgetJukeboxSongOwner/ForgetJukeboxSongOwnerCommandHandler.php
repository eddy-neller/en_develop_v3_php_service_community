<?php

declare(strict_types=1);

namespace App\Application\Jukebox\UseCase\Command\ForgetJukeboxSongOwner;

use App\Application\Jukebox\Port\SongRepositoryInterface;
use App\Application\Shared\CQRS\Command\CommandHandlerInterface;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\Jukebox\ValueObject\SongOwnerId;

/**
 * Réaction à la suppression d'un compte, déclenchée par un message du bus : ses morceaux restent
 * dans le jukebox, sans auteur, et ne sont plus retouchables que par l'administrateur. Toutes, ou aucune :
 * une seule transaction.
 *
 * Rejouée, elle ne trouve plus rien à cet auteur et ne change rien.
 */
final readonly class ForgetJukeboxSongOwnerCommandHandler implements CommandHandlerInterface
{
    public function __construct(
        private SongRepositoryInterface $songs,
        private ClockInterface $clock,
        private TransactionalInterface $transactional,
        private DomainEventBusInterface $eventBus,
    ) {
    }

    public function handle(ForgetJukeboxSongOwnerCommand $command): void
    {
        $ownerId = SongOwnerId::fromString($command->userAccountId);

        $this->transactional->transactional(function () use ($ownerId): void {
            $now = $this->clock->now();

            foreach ($this->songs->findByOwner($ownerId) as $song) {
                $song->forgetOwner($now);
                $this->songs->save($song);
                $this->eventBus->publishAll($song->releaseEvents());
            }
        });
    }
}
