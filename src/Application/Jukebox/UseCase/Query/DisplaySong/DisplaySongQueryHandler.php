<?php

declare(strict_types=1);

namespace App\Application\Jukebox\UseCase\Query\DisplaySong;

use App\Application\Jukebox\Port\SongRepositoryInterface;
use App\Application\Jukebox\ReadModel\SongItem;
use App\Application\Shared\CQRS\Query\QueryHandlerInterface;
use App\Domain\Jukebox\Exception\SongNotFoundException;
use App\Domain\Jukebox\Model\Song;
use App\Domain\Jukebox\ValueObject\SongId;

final readonly class DisplaySongQueryHandler implements QueryHandlerInterface
{
    public function __construct(
        private SongRepositoryInterface $songs,
    ) {
    }

    public function handle(DisplaySongQuery $query): SongItem
    {
        $song = $this->songs->findById(SongId::fromString($query->songId));

        if (!$song instanceof Song) {
            throw new SongNotFoundException();
        }

        return SongItem::fromSong($song);
    }
}
