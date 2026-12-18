<?php

declare(strict_types=1);

namespace App\Application\Jukebox\UseCase\Command\RecordSongListen;

use App\Application\Jukebox\Port\SongRepositoryInterface;
use App\Application\Shared\CQRS\Command\CommandHandlerInterface;
use App\Domain\Jukebox\Exception\SongNotFoundException;
use App\Domain\Jukebox\ValueObject\SongId;

/**
 * Une écoute d'un morceau par un visiteur.
 *
 * Volontairement **sans agrégat ni événement**, comme les clics du portfolio et les vues de la galerie :
 * la route est anonyme, et charger l'agrégat ou écrire une ligne d'outbox à chaque écoute ferait payer
 * au service le prix d'un compteur. L'incrément est une seule requête atomique.
 *
 * Conséquence assumée : aucun fait, donc aucune purge de cache. `nbListen` peut avoir jusqu'au TTL
 * des queries (une heure) de retard dans les lectures, et une écoute anonyme ne peut pas vider le
 * cache du jukebox.
 */
final readonly class RecordSongListenCommandHandler implements CommandHandlerInterface
{
    public function __construct(
        private SongRepositoryInterface $songs,
    ) {
    }

    public function handle(RecordSongListenCommand $command): void
    {
        if (!$this->songs->incrementListenCount(SongId::fromString($command->songId))) {
            throw new SongNotFoundException();
        }
    }
}
