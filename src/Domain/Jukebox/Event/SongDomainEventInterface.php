<?php

declare(strict_types=1);

namespace App\Domain\Jukebox\Event;

use App\Domain\Jukebox\ValueObject\SongId;

interface SongDomainEventInterface extends JukeboxDomainEventInterface
{
    public function getSongId(): SongId;
}
