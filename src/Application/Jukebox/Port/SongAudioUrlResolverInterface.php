<?php

declare(strict_types=1);

namespace App\Application\Jukebox\Port;

interface SongAudioUrlResolverInterface
{
    public function resolve(string $fileName): string;
}
