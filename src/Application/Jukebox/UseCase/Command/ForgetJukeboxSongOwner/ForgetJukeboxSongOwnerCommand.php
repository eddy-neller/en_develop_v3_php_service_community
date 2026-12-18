<?php

declare(strict_types=1);

namespace App\Application\Jukebox\UseCase\Command\ForgetJukeboxSongOwner;

use App\Application\Shared\CQRS\Command\CommandInterface;

final readonly class ForgetJukeboxSongOwnerCommand implements CommandInterface
{
    public function __construct(
        public string $userAccountId,
    ) {
    }
}
