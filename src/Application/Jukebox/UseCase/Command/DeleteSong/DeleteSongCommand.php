<?php

declare(strict_types=1);

namespace App\Application\Jukebox\UseCase\Command\DeleteSong;

use App\Application\Shared\CQRS\Command\CommandInterface;

final readonly class DeleteSongCommand implements CommandInterface
{
    public function __construct(
        public string $songId,
    ) {
    }
}
