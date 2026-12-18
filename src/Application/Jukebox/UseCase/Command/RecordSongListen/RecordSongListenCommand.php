<?php

declare(strict_types=1);

namespace App\Application\Jukebox\UseCase\Command\RecordSongListen;

use App\Application\Shared\CQRS\Command\CommandInterface;

final readonly class RecordSongListenCommand implements CommandInterface
{
    public function __construct(
        public string $songId,
    ) {
    }
}
