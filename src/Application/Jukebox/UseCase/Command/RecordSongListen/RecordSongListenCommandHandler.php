<?php

declare(strict_types=1);

namespace App\Application\Jukebox\UseCase\Command\RecordSongListen;

use App\Application\Jukebox\Port\SongRepositoryInterface;
use App\Application\Shared\CQRS\Command\CommandHandlerInterface;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\Jukebox\Exception\SongNotFoundException;
use App\Domain\Jukebox\Model\Song;
use App\Domain\Jukebox\ValueObject\SongId;

/**
 * Une écoute d'un morceau par un visiteur.
 *
 * L'agrégat enregistre le fait (`Song::recordListen()`), publié dans l'outbox comme tout fait du
 * jukebox : le `CacheInvalidationMiddleware` purge alors le tag `jukebox`, et le nouveau compte se
 * voit dès la relecture. Ce tag couvre tout le jukebox : chaque écoute vide donc le cache de toutes
 * ses catégories et de tous ses morceaux. Le compteur, lui, reste écrit par un `UPDATE … + 1`
 * atomique et non par `save()` : deux écoutes simultanées en comptent bien deux. Si cette requête ne
 * touche aucune ligne, le morceau a été supprimé entre la lecture et l'écriture : la transaction
 * s'annule, et le fait avec elle.
 *
 * Une écoute coûte une lecture, une écriture et une ligne d'outbox ; le quota Kong par IP de la
 * route en borne le nombre.
 */
final readonly class RecordSongListenCommandHandler implements CommandHandlerInterface
{
    public function __construct(
        private SongRepositoryInterface $songs,
        private ClockInterface $clock,
        private TransactionalInterface $transactional,
        private DomainEventBusInterface $eventBus,
    ) {
    }

    public function handle(RecordSongListenCommand $command): void
    {
        $songId = SongId::fromString($command->songId);

        $this->transactional->transactional(function () use ($songId): void {
            $song = $this->songs->findById($songId);

            if (!$song instanceof Song) {
                throw new SongNotFoundException();
            }

            $song->recordListen($this->clock->now());

            if (!$this->songs->incrementListenCount($songId)) {
                throw new SongNotFoundException();
            }

            $this->eventBus->publishAll($song->releaseEvents());
        });
    }
}
