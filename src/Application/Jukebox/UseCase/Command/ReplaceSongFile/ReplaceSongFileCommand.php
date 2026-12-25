<?php

declare(strict_types=1);

namespace App\Application\Jukebox\UseCase\Command\ReplaceSongFile;

use App\Application\Shared\CQRS\Command\CommandInterface;
use App\Application\Shared\Port\FileInterface;

final readonly class ReplaceSongFileCommand implements CommandInterface
{
    public function __construct(
        public string $songId,
        public FileInterface $songFile,
    ) {
    }
}
