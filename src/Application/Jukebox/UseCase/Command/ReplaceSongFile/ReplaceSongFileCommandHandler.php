<?php

declare(strict_types=1);

namespace App\Application\Jukebox\UseCase\Command\ReplaceSongFile;

use App\Application\Jukebox\Port\SongAudioReaderInterface;
use App\Application\Jukebox\Port\SongAudioStorageInterface;
use App\Application\Jukebox\Port\SongRepositoryInterface;
use App\Application\Jukebox\ReadModel\SongItem;
use App\Application\Shared\CQRS\Command\CommandHandlerInterface;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\Jukebox\Exception\SongNotFoundException;
use App\Domain\Jukebox\Model\Song;
use App\Domain\Jukebox\ValueObject\SongFile;
use App\Domain\Jukebox\ValueObject\SongId;
use Exception;

/**
 * Même trajet que le dépôt : le nouveau fichier part dans le bucket avant la transaction, et en est
 * retiré si elle échoue. L'ancien n'est supprimé qu'une fois le changement validé. Le titre ne
 * change pas : il ne suit le fichier qu'au premier dépôt.
 */
final readonly class ReplaceSongFileCommandHandler implements CommandHandlerInterface
{
    public function __construct(
        private SongRepositoryInterface $songs,
        private SongAudioReaderInterface $audioReader,
        private SongAudioStorageInterface $audioStorage,
        private ClockInterface $clock,
        private TransactionalInterface $transactional,
        private DomainEventBusInterface $eventBus,
    ) {
    }

    public function handle(ReplaceSongFileCommand $command): SongItem
    {
        $songId = SongId::fromString($command->songId);
        $audio = $this->audioReader->read($command->songFile);
        $weight = $command->songFile->getSize();
        $fileName = $this->audioStorage->store($command->songFile);

        try {
            $replacement = $this->transactional->transactional(
                function () use ($songId, $audio, $weight, $fileName): array {
                    $song = $this->songs->findByIdForUpdate($songId);

                    if (!$song instanceof Song) {
                        throw new SongNotFoundException();
                    }

                    $previousFileName = $song->getFile()->getName();
                    $song->replaceFile(SongFile::of($fileName, $audio['msDuration'], $weight), $this->clock->now());
                    $this->songs->save($song);
                    $this->eventBus->publishAll($song->releaseEvents());

                    return ['previousFileName' => $previousFileName, 'song' => $song];
                },
            );
        } catch (Exception $exception) {
            $this->audioStorage->remove($fileName);

            throw $exception;
        }

        $this->audioStorage->remove($replacement['previousFileName']);

        return SongItem::fromSong($replacement['song']);
    }
}
