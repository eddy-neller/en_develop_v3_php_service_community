<?php

declare(strict_types=1);

namespace App\Application\Jukebox\Port;

use App\Application\Shared\Port\FileInterface;

interface SongAudioStorageInterface
{
    /**
     * @return string le nom sous lequel le fichier est rangé, choisi par le stockage
     */
    public function store(FileInterface $file): string;

    /**
     * Ne lève rien : appelée après le commit, son échec ne doit pas défaire une commande validée.
     */
    public function remove(string $fileName): void;
}
