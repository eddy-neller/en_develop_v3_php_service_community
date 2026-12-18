<?php

declare(strict_types=1);

namespace App\Application\Jukebox\UseCase\Command\UploadSong;

use App\Application\Jukebox\Port\CategoryRepositoryInterface;
use App\Application\Jukebox\Port\SongAudioReaderInterface;
use App\Application\Jukebox\Port\SongAudioStorageInterface;
use App\Application\Jukebox\Port\SongRepositoryInterface;
use App\Application\Jukebox\ReadModel\SongItem;
use App\Application\Shared\CQRS\Command\CommandHandlerInterface;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\Jukebox\Exception\CategoryNotFoundException;
use App\Domain\Jukebox\Model\Category;
use App\Domain\Jukebox\Model\Song;
use App\Domain\Jukebox\ValueObject\CategoryId;
use App\Domain\Jukebox\ValueObject\SongFile;
use App\Domain\Jukebox\ValueObject\SongOwnerId;
use App\Domain\Jukebox\ValueObject\SongTitle;
use Exception;
use LogicException;

/**
 * Dépôt d'un morceau, fichier et catégorie ensemble : l'ancienne API créait d'abord un morceau sans
 * fichier, puis l'envoyait par une seconde route ; un morceau sans fichier n'a pas de sens ici.
 *
 * Le titre est celui qu'on donne, sinon celui des tags du fichier, sinon le nom du fichier envoyé
 * (le seul qu'affichait l'ancienne API). Il est validé avant le dépôt dans le bucket.
 *
 * Le dépôt dans le bucket se fait **hors** transaction : c'est un appel réseau, borné à 30 s, qu'on
 * ne tient pas sous verrou. Il précède le commit, si bien qu'un échec de la transaction laisse un
 * objet que rien ne référence : il est retiré aussitôt. Le compteur de la catégorie, lui, suit
 * le morceau dans la transaction (`SongRepositoryInterface::add()`).
 */
final readonly class UploadSongCommandHandler implements CommandHandlerInterface
{
    public function __construct(
        private SongRepositoryInterface $songs,
        private CategoryRepositoryInterface $categories,
        private SongAudioReaderInterface $audioReader,
        private SongAudioStorageInterface $audioStorage,
        private ClockInterface $clock,
        private TransactionalInterface $transactional,
        private DomainEventBusInterface $eventBus,
    ) {
    }

    public function handle(UploadSongCommand $command): SongItem
    {
        // La route est réservée aux modérateurs : un token sans `sub` est une erreur de configuration.
        $ownerId = SongOwnerId::fromString($command->ownerId ?? throw new LogicException('A song needs an owner.'));
        $categoryId = CategoryId::fromString($command->categoryId);
        $audio = $this->audioReader->read($command->songFile);
        $title = $this->titleOf($command, $audio['title']);
        $weight = $command->songFile->getSize();

        $fileName = $this->audioStorage->store($command->songFile);

        try {
            $song = $this->transactional->transactional(function () use ($ownerId, $categoryId, $title, $audio, $weight, $fileName): Song {
                if (!$this->categories->findById($categoryId) instanceof Category) {
                    throw new CategoryNotFoundException('The category does not exist.');
                }

                $song = Song::upload(
                    id: $this->songs->nextIdentity(),
                    categoryId: $categoryId,
                    ownerId: $ownerId,
                    title: $title,
                    file: SongFile::of($fileName, $audio['msDuration'], $weight),
                    now: $this->clock->now(),
                );

                $this->songs->add($song);
                $this->eventBus->publishAll($song->releaseEvents());

                return $song;
            });
        } catch (Exception $exception) {
            $this->audioStorage->remove($fileName);

            throw $exception;
        }

        return SongItem::fromSong($song);
    }

    private function titleOf(UploadSongCommand $command, ?string $tagTitle): SongTitle
    {
        if (null !== $command->title) {
            return SongTitle::fromString($command->title);
        }

        if (null !== $tagTitle) {
            return SongTitle::fromString($tagTitle);
        }

        return SongTitle::fromFileName($command->fileName ?? '');
    }
}
