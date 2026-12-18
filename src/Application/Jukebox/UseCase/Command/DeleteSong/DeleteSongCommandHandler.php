<?php

declare(strict_types=1);

namespace App\Application\Jukebox\UseCase\Command\DeleteSong;

use App\Application\Jukebox\Port\SongAudioStorageInterface;
use App\Application\Jukebox\Port\SongRepositoryInterface;
use App\Application\Shared\CQRS\Command\CommandHandlerInterface;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\Jukebox\Exception\SongNotFoundException;
use App\Domain\Jukebox\Model\Song;
use App\Domain\Jukebox\ValueObject\SongId;
use App\Domain\Jukebox\ValueObject\SongOwnerId;

final readonly class DeleteSongCommandHandler implements CommandHandlerInterface
{
    public function __construct(
        private SongRepositoryInterface $songs,
        private SongAudioStorageInterface $audioStorage,
        private ClockInterface $clock,
        private TransactionalInterface $transactional,
        private DomainEventBusInterface $eventBus,
    ) {
    }

    public function handle(DeleteSongCommand $command): void
    {
        $songId = SongId::fromString($command->songId);
        $editorId = null !== $command->editorId ? SongOwnerId::fromString($command->editorId) : null;

        $fileName = $this->transactional->transactional(function () use ($command, $songId, $editorId): string {
            $song = $this->songs->findById($songId);

            if (!$song instanceof Song) {
                throw new SongNotFoundException();
            }

            $song->assertEditableBy($editorId, $command->isAdministrator);
            $song->delete($this->clock->now());

            $this->songs->delete($song);
            $this->eventBus->publishAll($song->releaseEvents());

            return $song->getFile()->getName();
        });

        // Après le commit seulement : une suppression annulée ne doit pas avoir perdu son fichier.
        $this->audioStorage->remove($fileName);
    }
}
