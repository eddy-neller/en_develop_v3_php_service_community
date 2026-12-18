<?php

declare(strict_types=1);

namespace App\Application\Jukebox\UseCase\Command\UpdateSong;

use App\Application\Jukebox\Port\CategoryRepositoryInterface;
use App\Application\Jukebox\Port\SongRepositoryInterface;
use App\Application\Jukebox\ReadModel\SongItem;
use App\Application\Shared\CQRS\Command\CommandHandlerInterface;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\Jukebox\Exception\CategoryNotFoundException;
use App\Domain\Jukebox\Exception\SongNotFoundException;
use App\Domain\Jukebox\Model\Category;
use App\Domain\Jukebox\Model\Song;
use App\Domain\Jukebox\ValueObject\CategoryId;
use App\Domain\Jukebox\ValueObject\SongId;
use App\Domain\Jukebox\ValueObject\SongOwnerId;
use App\Domain\Jukebox\ValueObject\SongTitle;

/**
 * Nouveau titre, nouvelle catégorie, ou les deux. Un champ absent ne change pas.
 *
 * Changer de catégorie fait bouger deux compteurs (l'ancienne perd un morceau, la nouvelle en
 * gagne un), dans la même transaction que le morceau : `SongRepositoryInterface::save()`.
 */
final readonly class UpdateSongCommandHandler implements CommandHandlerInterface
{
    public function __construct(
        private SongRepositoryInterface $songs,
        private CategoryRepositoryInterface $categories,
        private ClockInterface $clock,
        private TransactionalInterface $transactional,
        private DomainEventBusInterface $eventBus,
    ) {
    }

    public function handle(UpdateSongCommand $command): SongItem
    {
        $songId = SongId::fromString($command->songId);
        $editorId = null !== $command->editorId ? SongOwnerId::fromString($command->editorId) : null;
        $title = null !== $command->title ? SongTitle::fromString($command->title) : null;
        $categoryId = null !== $command->categoryId ? CategoryId::fromString($command->categoryId) : null;

        $song = $this->transactional->transactional(function () use ($command, $songId, $editorId, $title, $categoryId): Song {
            $song = $this->songs->findById($songId);

            if (!$song instanceof Song) {
                throw new SongNotFoundException();
            }

            $song->assertEditableBy($editorId, $command->isAdministrator);
            $now = $this->clock->now();

            if ($title instanceof SongTitle) {
                $song->rename($title, $now);
            }

            if ($categoryId instanceof CategoryId) {
                if (!$this->categories->findById($categoryId) instanceof Category) {
                    throw new CategoryNotFoundException('The category does not exist.');
                }

                $song->moveTo($categoryId, $now);
            }

            $this->songs->save($song);
            $this->eventBus->publishAll($song->releaseEvents());

            return $song;
        });

        return SongItem::fromSong($song);
    }
}
